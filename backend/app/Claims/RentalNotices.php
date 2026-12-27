<?php

namespace App\Claims;

use App\Mail\RentalNoticeMail;
use App\Models\Persona;
use App\Models\Pretenzija;
use App\Models\Rezervacija;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Resend\Exceptions\ErrorException as ResendError;

final class RentalNotices
{
    public const CHAT_MESSAGE = 'chat_message';

    public static function unreadCount(int $person): int
    {
        return DB::table('rental_notices')->where('persona_id', $person)->whereNull('read_at')->count();
    }

    public static function message(int $id, int $recipient): void
    {
        DB::table('rental_notices')->insert([
            'persona_id' => $recipient, 'chat_message_id' => $id,
            'event' => self::CHAT_MESSAGE, 'reference' => 'chat-'.$id,
            'created_at' => now(), 'processed_at' => now(),
        ]);
    }

    private static function queue(int $booking, int $recipient, string $event, string $reference, bool $email = true): void
    {
        DB::table('rental_notices')->insertOrIgnore([
            'rezervacija_id' => $booking, 'persona_id' => $recipient,
            'event' => $event, 'reference' => $reference, 'created_at' => now(),
            'processed_at' => $email ? null : now(),
        ]);
    }

    public static function parties(int $id, string $event, string $reference, ?int $actor = null, bool $email = true): void
    {
        $booking = Rezervacija::findOrFail($id);
        foreach ([$booking->klients->persona_id, $booking->transportlidzeklis->sniedzejs->persona_id] as $recipient) {
            $own = (int) $recipient === $actor;
            $label = $own && $event === 'cancel_requested' ? 'cancel_submitted' : $event;
            self::queue($id, $recipient, $label, $reference, $email && ! $own);
        }
        if (in_array($event, ['partial', 'disputed', 'cancel_priority'], true)) {
            foreach (Persona::where('loma', 'administrators')->whereNotNull('email_verified_at')->pluck('persona_id') as $admin) {
                self::queue($id, $admin, $event, $reference);
            }
        }
    }

    public static function overdue(): void
    {
        $late = Rezervacija::where('apmaksas_statuss', 'apmaksata')->whereNull('cancelled_at')->whereNull('expired_at')
            ->whereNotNull('faktiskais_sakums')->whereNull('returned_at')->whereNull('return_signed_at')->where('beigu_laiks', '<=', now());
        foreach ($late->lazyById(100) as $booking) {
            $id = $booking->getKey();
            self::parties($id, 'overdue', 'overdue');
            $affected = $booking->transportlidzeklis->rezervacijas()
                ->where('apmaksas_statuss', 'apmaksata')->whereNull('faktiskais_sakums')
                ->whereNull('cancelled_at')->whereNull('no_show_reported_at')->whereNull('no_show_closed_at')->where('beigu_laiks', '>', now());
            foreach ($affected->with('klients')->get() as $next) {
                // Only reference the recipient's own reservation in mail.
                self::queue($next->getKey(), $next->klients->persona_id, 'conflict', 'conflict-'.$id);
                self::queue($next->getKey(), $booking->transportlidzeklis->sniedzejs->persona_id, 'conflict', 'conflict-'.$id);
            }
        }
    }

    public static function target(string $event): string
    {
        return match (true) {
            $event === self::CHAT_MESSAGE => 'messages',
            str_starts_with($event, 'contract_') => 'contract',
            $event === 'handover_required' => 'handover',
            in_array($event, ['return_required', 'overdue'], true) => 'return',
            str_starts_with($event, 'deposit_'), in_array($event, ['booking_paid', 'conflict'], true),
                RentalReminders::scheduled($event) => 'booking',
            default => 'claim',
        };
    }

    private static function shouldEmail(object $item, Persona $person): bool
    {
        $event = $item->event;
        if (RentalReminders::scheduled($event)) {
            return $person->email_reminders && RentalReminders::relevant($item->rezervacija_id, $event);
        }
        if (in_array($event, ['supplement', 'review', 'completed'], true)) {
            return $person->email_updates;
        }
        if (in_array($event, ['overdue', 'conflict'], true)) {
            $late = $event === 'overdue' ? $item->rezervacija_id : substr($item->reference, strlen('conflict-'));

            return Rezervacija::whereKey($late)->whereNull('returned_at')->whereNull('cancelled_at')->exists()
                && Rezervacija::whereKey($item->rezervacija_id)->whereNull('cancelled_at')->whereNull('no_show_reported_at')
                    ->when($event === 'conflict', fn ($q) => $q->whereNull('faktiskais_sakums')->where('beigu_laiks', '>', now()))->exists();
        }
        if (in_array($event, ['cancel_requested', 'cancel_priority', 'cancel_reminder', 'unanswered'], true)) {
            $case = Pretenzija::find($item->rezervacija_id);
            if ($event === 'unanswered') {
                return $case?->statuss === 'waiting' && $case->canReview() && ! $case->priority_at;
            }
            if ($case?->kind !== 'cancellation' || ($event === 'cancel_priority' ? ! $case->priority_at : $case->statuss !== 'waiting')) {
                return false;
            }

            if ($event === 'cancel_reminder') {
                return ! $case->priority_at && $item->reference === 'remind-'.$case->history()->where('event', 'cancel_requested')->max('id');
            }

            return $item->reference === 'claim-'.$case->history()->where('event', $event)->max('id');
        }

        return true;
    }

    public static function deliver(): void
    {
        $waiting = Pretenzija::where('kind', 'cancellation')->where('statuss', 'waiting')
            ->whereNull('priority_at')->where('created_at', '<=', now()->subHours(12))
            ->select('rezervacija_id')
            ->withMax(['history as last_cancel_request' => fn ($q) => $q->where('event', 'cancel_requested')], 'id')
            ->with('rezervacija:rezervacija_id,transportlidzeklis_id',
                'rezervacija.transportlidzeklis:transportlidzeklis_id,sniedzejs_id',
                'rezervacija.transportlidzeklis.sniedzejs:sniedzejs_id,persona_id');
        foreach ($waiting->lazyById(100) as $case) {
            $request = $case->last_cancel_request;
            if ($request) {
                self::queue($case->getKey(), $case->rezervacija->transportlidzeklis->sniedzejs->persona_id,
                    'cancel_reminder', 'remind-'.$request);
            }
        }

        $unanswered = Pretenzija::where('statuss', 'waiting')->whereNull('priority_at')
            ->where('created_at', '<=', now()->subHours(Pretenzija::RESPONSE_HOURS))
            ->select('rezervacija_id')
            ->with(['history' => fn ($q) => $q->whereIn('event', ['requested', 'cancel_requested', 'no_show'])
                ->select('id', 'rezervacija_id', 'revision')]);
        $admins = null;
        foreach ($unanswered->lazyById(100) as $case) {
            $admins ??= Persona::where('loma', 'administrators')->whereNotNull('email_verified_at')->pluck('persona_id');
            if ($admins->isEmpty()) {
                break;
            }
            $reference = $case->history->count() > 1 ? 'unanswered-'.$case->history->last()->id : 'unanswered';
            foreach ($admins as $admin) {
                self::queue($case->getKey(), $admin, 'unanswered', $reference);
            }
        }

        $pending = DB::table('rental_notices')->whereNotNull('rezervacija_id')->whereNull('processed_at');
        foreach ((clone $pending)->orderBy('id')->limit(200)->get() as $item) {
            // Reserve before sending. An ambiguous timeout must not send duplicate mail.
            if (! (clone $pending)->where('id', $item->id)->update(['processed_at' => now()])) {
                continue;
            }
            $person = Persona::find($item->persona_id);
            if (! $person?->epasts || ! $person->hasVerifiedEmail() || ! self::shouldEmail($item, $person)) {
                continue;
            }
            $lang = $person->preferred_locale ?: config('app.locale');
            try {
                Mail::to($person->epasts)->locale($lang)->send(new RentalNoticeMail(
                    $item->rezervacija_id, $item->event, $person->loma === 'administrators'
                ));
            } catch (\Throwable $error) {
                // Only an explicit rejection is safe to retry. Leave the rest
                // of this batch pending until the next scheduler tick.
                $cause = $error->getPrevious();
                if ($cause instanceof ResendError && $cause->getErrorType() === 'rate_limit_exceeded') {
                    DB::table('rental_notices')->where('id', $item->id)->update(['processed_at' => null]);
                    logger()->warning('Rental mail rate limited', ['notice' => $item->id]);

                    return;
                }
                logger()->warning('Rental mail delivery uncertain', ['notice' => $item->id]);
            }
        }
    }
}
