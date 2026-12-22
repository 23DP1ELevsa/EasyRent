<?php

namespace App\Http\Controllers;

use App\Models\DrosibasNauda;
use App\Models\Maksajums;
use App\Models\Persona;
use App\Models\Rezervacija;
use App\Models\TransportlidzeklaFoto;
use App\Payments\StripeGateway;
use App\Payments\StripePayments;
use App\Signing\ReturnDocument;
use App\Signing\Signing;
use App\Support\AccountRestrictions;
use App\Support\RentalPricing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

final class DepositController extends Controller
{
    private const ACTIONS = [
        'complete' => ['pakalpojumu_sniedzejs', 'paid'],
        'refund' => ['pakalpojumu_sniedzejs', 'awaiting_return'],
        'request' => ['pakalpojumu_sniedzejs', 'awaiting_return'],
        'accept' => ['klients', 'requested'],
        'dispute' => ['klients', 'requested'],
        'resolve' => ['administrators', 'disputed'],
        'retry' => ['administrators', 'refund_failed'],
    ];

    private function authorizeParty(Persona $actor, Rezervacija $booking): void
    {
        $allowed = match ($actor->loma) {
            'klients' => (int) $actor->klients?->getKey() === (int) $booking->klients_id,
            'pakalpojumu_sniedzejs' => (int) $actor->pakalpojumuSniedzejs?->getKey() === (int) $booking->transportlidzeklis->sniedzejs_id,
            'administrators' => $actor->hasVerifiedEmail(),
            default => false,
        };
        abort_unless($allowed, 403, __('admin.forbidden'));
    }

    public function evidence(Request $request, int $id, int $file)
    {
        $booking = Rezervacija::findOrFail($id);
        $this->authorizeParty($request->user(), $booking);
        $image = $booking->deposit()->firstOrFail()->evidence()->findOrFail($file);

        return response(base64_decode($image->content, true), 200, [
            'Content-Type' => $image->mime_type,
            'Content-Disposition' => 'attachment; filename="evidence-'.$file.'.'.explode('/', $image->mime_type)[1].'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function change(Request $request, int $id, string $action, StripePayments $stripe)
    {
        abort_unless(isset(self::ACTIONS[$action]), 404);
        [$role, $expected] = self::ACTIONS[$action];
        abort_unless($request->user()->loma === $role, 403, __('admin.forbidden'));
        $this->authorizeParty($request->user(), Rezervacija::findOrFail($id));
        $data = $this->validateAction($request, $action);

        $payment = DB::transaction(function () use ($request, $id, $action, $role, $expected, $data) {
            $actor = Persona::lockForUpdate()->findOrFail($request->user()->getKey());
            AccountRestrictions::assertCurrent($request->user(), $actor);
            AccountRestrictions::assertUnblocked($actor);
            abort_unless($actor->loma === $role && $actor->hasVerifiedEmail(), 403, __('admin.forbidden'));
            $booking = Rezervacija::lockForUpdate()->findOrFail($id);
            $this->authorizeParty($actor, $booking);
            $payment = $booking->maksajumi()->lockForUpdate()->first();
            $deposit = $booking->deposit()->lockForUpdate()->firstOrFail();
            abort_unless($deposit->statuss === $expected && $deposit->matchesPayment($booking, $payment),
                409, __('deposit.conflict'));

            if ($booking->requiresReturn()) {
                abort_unless($action !== 'complete' && $booking->returned_at && $booking->return_signed_at, 409, __('deposit.conflict'));
                $return = ReturnDocument::load($id);
                abort_unless($return->act?->statuss === 'completed' && Signing::complete($return), 409, __('deposit.conflict'));
            }

            $reason = $data['reason'] ?? null;
            if ($action === 'complete') {
                // A test return changes deposit eligibility only, never the booked calendar.
                $deposit->transition('awaiting_return', $actor, event: 'completed');
                return null;
            }
            if ($action === 'request') {
                $amount = RentalPricing::cents((string) $data['amount']);
                abort_unless($amount > 0 && $amount <= $deposit->amount_cents, 422, __('deposit.limit'));
                foreach ($data['evidence'] as $image) {
                    $deposit->evidence()->create(['mime_type' => $image->getMimeType(), 'content' => base64_encode($image->getContent())]);
                }
                $deposit->requested_cents = $amount;
                $deposit->transition('requested', $actor, $amount, $reason);
                return null;
            }
            if ($action === 'dispute') {
                $deposit->transition('disputed', $actor, $deposit->requested_cents, $reason);
                return null;
            }
            if ($action === 'retry') {
                // A different key is only safe after Stripe conclusively rejected the previous attempt.
                abort_unless($deposit->stripe_refund_id && $deposit->error_code === 'refund_failed'
                    && $payment->refunds()->whereKey($deposit->stripe_refund_id)->whereIn('status', ['failed', 'canceled'])->exists(),
                    409, __('deposit.conflict'));
            }
            $retained = match ($action) {
                'accept' => $deposit->requested_cents,
                'resolve' => RentalPricing::cents((string) $data['amount']),
                'retry' => $deposit->retained_cents,
                'refund' => 0,
            };
            abort_if($retained > $deposit->requested_cents || $retained > $deposit->amount_cents, 422, __('deposit.limit'));
            $deposit->retained_cents = $retained;
            $refund = $deposit->amount_cents - $retained;
            if (in_array($action, ['accept', 'resolve'], true)) {
                $deposit->transition($expected, $actor, $retained, $reason, $action);
            }
            if (! $refund) {
                $deposit->transition('retained', $actor, $retained);
                return null;
            }

            abort_unless(StripeGateway::configured(), 503, __('payment.configuration'));
            $deposit->refund_key = (string) Str::uuid();
            $deposit->refund_started_at = now();
            $deposit->stripe_refund_id = null;
            $deposit->error_code = null;
            $deposit->transition('refunding', $actor, $refund, event: $action === 'retry' ? 'retry' : 'refunding');
            $payment->refund_status = 'pending';
            $payment->sync_after = now();
            $payment->save();

            return $payment;
        }, 3);

        if ($payment instanceof Maksajums) {
            try {
                $stripe->sync($payment, readRefunds: true);
            } catch (\Throwable $e) {
                // The durable sync_after job will reconcile even a lost Stripe response.
                logger()->warning('Deposit refund deferred', ['booking' => $id, 'type' => $e::class]);
            }
        }
        $deposit = DrosibasNauda::with(['history', 'evidence:id,rezervacija_id,mime_type'])->findOrFail($id);
        if ($action === 'request') {
            $this->notifyClient($deposit);
        }

        return response()->json($deposit)->header('Cache-Control', 'private, no-store');
    }

    private function validateAction(Request $request, string $action): array
    {
        $rules = [];
        if (in_array($action, ['request', 'resolve'], true)) {
            $rules = [
                'amount' => ['required', 'numeric', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/D'],
                'reason' => ['required', 'string', 'max:2000'],
            ];
        }
        if ($action === 'request') {
            $rules['evidence'] = ['required', 'array', 'list', 'min:1', 'max:3'];
            $rules['evidence.*'] = TransportlidzeklaFoto::fileRules();
        }
        if ($action === 'dispute') {
            $rules['reason'] = ['nullable', 'string', 'max:2000'];
        }

        return $request->validate($rules, [
            'amount.*' => __('deposit.limit'), 'reason.*' => __('deposit.reason'),
            'evidence.*' => __('deposit.evidence'), 'evidence.*.*' => __('deposit.evidence'),
        ]);
    }

    private function notifyClient(DrosibasNauda $deposit): void
    {
        $client = $deposit->rezervacija->klients->persona;
        if (! $client?->epasts) {
            return;
        }
        $locale = $client->preferred_locale ?: config('app.locale');
        $subject = __('deposit.title', [], $locale).' #'.$deposit->getKey();
        $message = __('deposit.notice', ['amount' => RentalPricing::euros($deposit->requested_cents)], $locale);
        try {
            Mail::raw($message, fn ($mail) => $mail->to($client->epasts)->subject($subject));
        } catch (\Throwable) {
            // The request also remains visible in the client's dashboard until answered.
            logger()->warning('Deposit notice delivery failed', ['booking' => $deposit->getKey()]);
        }
    }
}
