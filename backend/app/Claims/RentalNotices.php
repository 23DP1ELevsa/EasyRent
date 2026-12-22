<?php

namespace App\Claims;

use App\Models\Persona;
use App\Models\Pretenzija;
use App\Models\Rezervacija;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

final class RentalNotices
{
    private static function queue(int $booking, int $recipient, string $event, string $reference): void
    {
        DB::table('rental_notices')->insertOrIgnore([
            'rezervacija_id' => $booking, 'persona_id' => $recipient,
            'event' => $event, 'reference' => $reference, 'created_at' => now(),
        ]);
    }

    public static function parties(int $id, string $event, string $reference, ?int $actor = null): void
    {
        $booking = Rezervacija::findOrFail($id);
        foreach ([$booking->klients->persona_id, $booking->transportlidzeklis->sniedzejs->persona_id] as $recipient) {
            if ((int) $recipient !== $actor) {
                self::queue($id, $recipient, $event, $reference);
            }
        }
        if (in_array($event, ['partial', 'disputed'], true)) {
            foreach (Persona::where('loma', 'administrators')->whereNotNull('email_verified_at')->pluck('persona_id') as $admin) {
                self::queue($id, $admin, $event, $reference);
            }
        }
    }

    public static function overdue(): void
    {
        $late = Rezervacija::whereNotNull('faktiskais_sakums')->whereNull('returned_at')->where('beigu_laiks', '<=', now());
        foreach ($late->lazyById(100) as $booking) {
            $id = $booking->getKey();
            self::parties($id, 'overdue', 'overdue');
            $affected = $booking->transportlidzeklis->rezervacijas()
                ->where('apmaksas_statuss', 'apmaksata')->whereNull('faktiskais_sakums')
                ->whereNull('cancelled_at')->whereNull('no_show_closed_at')->where('beigu_laiks', '>', now());
            foreach ($affected->with('klients')->get() as $next) {
                // Only reference the recipient's own reservation in mail.
                self::queue($next->getKey(), $next->klients->persona_id, 'conflict', 'conflict-'.$id);
                self::queue($next->getKey(), $booking->transportlidzeklis->sniedzejs->persona_id, 'conflict', 'conflict-'.$id);
            }
        }
    }

    public static function deliver(): void
    {
        $unanswered = Pretenzija::where('statuss', 'waiting')
            ->where('created_at', '<=', now()->subHours(Pretenzija::RESPONSE_HOURS));
        $admins = Persona::where('loma', 'administrators')->whereNotNull('email_verified_at')->pluck('persona_id');
        foreach ($unanswered->lazyById(100) as $case) {
            foreach ($admins as $admin) {
                self::queue($case->getKey(), $admin, 'unanswered', 'unanswered');
            }
        }

        $pending = DB::table('rental_notices')->whereNull('processed_at');
        foreach ((clone $pending)->orderBy('id')->limit(200)->get() as $item) {
            // Reserve before SMTP. An ambiguous timeout must not send duplicate mail.
            if (! (clone $pending)->where('id', $item->id)->update(['processed_at' => now()])) {
                continue;
            }
            $person = Persona::find($item->persona_id);
            if (! $person?->epasts || ! $person->hasVerifiedEmail()) {
                continue;
            }
            $lang = $person->preferred_locale ?: config('app.locale');
            $subject = 'EasyRent #'.$item->rezervacija_id.' · '.__('claims.'.$item->event, [], $lang);
            try {
                Mail::raw($subject."\n".__('claims.details', [], $lang), fn ($mail) => $mail->to($person->epasts)->subject($subject));
            } catch (\Throwable) {
                logger()->warning('Rental mail delivery uncertain', ['notice' => $item->id]);
            }
        }
    }
}
