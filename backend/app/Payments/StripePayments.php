<?php

namespace App\Payments;

use App\Claims\RentalNotices;
use App\Mail\ReservationInvoiceMail;
use App\Models\DrosibasNauda;
use App\Models\LietotajaIerobezojums as Restriction;
use App\Models\Maksajums;
use App\Models\Persona;
use App\Models\Rezervacija;
use App\Models\Transportlidzeklis;
use App\Signing\Signing;
use App\Signing\SigningNotices;
use App\Support\AccountRestrictions;
use App\Support\RentalAvailability;
use App\Support\RentalPricing;
use App\Support\ReservationInvoice;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Stripe\Charge;
use Stripe\PaymentIntent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class StripePayments
{
    public function __construct(private StripeGateway $gateway, private PaymentRefunds $refunds) {}

    /** Caller holds the vehicle and reservation locks. No HTTP inside this transaction. */
    public function prepare(Rezervacija $booking): Maksajums
    {
        RentalPricing::checkPaymentAmount(RentalPricing::cents($booking->kopa_summa));
        abort_unless(StripeGateway::configured(), 503, __('payment.configuration'));

        return $booking->maksajumi()->firstOrCreate([], [
            'summa' => $booking->kopa_summa,
            'statuss' => 'gaida',
            'tranzakcijas_numurs' => 'ER-'.Str::uuid(),
            'is_test' => true,
            'payment_method' => 'unknown',
            'stripe_status' => 'creating',
            'sync_after' => now(),
        ]);
    }

    /**
     * All entry points re-read Stripe. A short database lease survives worker
     * crashes and keeps simultaneous tabs, events and cron from racing writes.
     * It never changes the reservation deadline.
     */
    public function sync(Maksajums $payment, bool $initializeOnly = false, bool $readRefunds = false): array
    {
        if (! $payment->is_test || ! StripeGateway::configured()) {
            throw new \LogicException('Stripe sandbox unavailable');
        }
        $token = (string) Str::uuid();
        $row = Maksajums::whereKey($payment->getKey());
        $claimed = (clone $row)->where(fn ($q) => $q->whereNull('sync_until')->orWhere('sync_until', '<=', now()))
            ->update(['sync_until' => now()->addSeconds(90), 'sync_token' => $token, 'sync_after' => now()->addMinute()]);
        if (! $claimed) {
            throw new PaymentInProgress;
        }

        try {
            return $this->process($payment->refresh(), $initializeOnly, $readRefunds);
        } catch (\Throwable $error) {
            DrosibasNauda::reportError($payment->rezervacija_id, 'sync_unavailable');
            throw $error;
        } finally {
            $row->where('sync_token', $token)->update(['sync_token' => null, 'sync_until' => null]);
        }
    }

    private function process(Maksajums $payment, bool $initializeOnly, bool $readRefunds): array
    {
        $booking = $payment->rezervacija;
        if (! $payment->stripe_intent_id) {
            if ($booking->reservation_status !== 'pending_payment') {
                // A lost creation response can still be recovered by payment_intent.created.
                $this->finishCancelled($payment);

                return ['status' => 'canceled'];
            }
            $intent = $this->gateway->create($payment);
            $this->verify($payment, $intent);
            $payment->stripe_intent_id = $intent->id;
            $payment->stripe_status = $intent->status;
            $payment->save();
        }
        if ($initializeOnly) {
            return ['status' => $payment->stripe_status];
        }

        $intent = $this->gateway->retrieve($payment->stripe_intent_id);
        $this->verify($payment, $intent);

        if ($intent->status === 'requires_capture') {
            if ($intent->amount_capturable !== $intent->amount || ! $this->eligibleCard($intent)
                || ! $this->commitDecision($payment, $intent, false)) {
                return $this->cancel($payment);
            }
            // Persisted 'capturing' is recoverable even if this request times out.
            $intent = $this->gateway->capture($intent->id);
            $this->verify($payment, $intent);
        }

        if ($intent->status === 'succeeded') {
            if ($intent->amount_received !== $intent->amount || ! $intent->latest_charge->captured
                || $intent->latest_charge->amount_captured !== $intent->amount) {
                throw new \UnexpectedValueException('Incomplete capture');
            }
            $confirmed = $this->commitDecision($payment, $intent, true);
            if ($readRefunds || ! $confirmed || $payment->refund_status || $intent->latest_charge->amount_refunded > 0) {
                $this->refunds->reconcile($payment, ! $confirmed, $intent->latest_charge->amount_refunded);
            }

            return ['status' => $confirmed ? 'succeeded' : 'released'];
        }

        if ($intent->status === 'canceled') {
            $this->finishCancelled($payment);

            return ['status' => 'canceled'];
        }

        $active = $booking->refresh()->reservation_status === 'pending_payment';
        if (! $active && in_array($intent->status, ['requires_action', 'requires_confirmation', 'requires_payment_method', 'requires_capture'], true)) {
            return $this->cancel($payment);
        }
        $payment->stripe_status = $intent->status;
        if ($intent->latest_charge instanceof Charge && $this->eligibleCard($intent)) {
            $payment->payment_method = $intent->latest_charge->payment_method_details->card->wallet->type ?? 'card';
        }
        $payment->statuss = $intent->status === 'requires_payment_method' && $intent->last_payment_error ? 'atteikts' : 'gaida';
        $payment->save();
        if ($payment->statuss === 'atteikts') {
            DrosibasNauda::reportError($booking->getKey(), 'payment_failed');
        }
        if (! $active || ! in_array($intent->status, ['requires_action', 'requires_confirmation', 'requires_payment_method'], true)) {
            return ['status' => 'processing'];
        }

        return [
            'status' => $intent->status,
            'failed' => (bool) $intent->last_payment_error,
            'client_secret' => $intent->client_secret,
            'publishable_key' => config('services.stripe.key'),
        ];
    }

    public function verify(Maksajums $payment, PaymentIntent $intent, bool $snapshot = false): void
    {
        if ($intent->livemode !== false || $intent->capture_method !== 'manual' || $intent->currency !== 'eur'
            || $payment->currency !== 'eur' || ! $payment->is_test || ! str_starts_with((string) $intent->id, 'pi_')
            || ($payment->stripe_intent_id && $payment->stripe_intent_id !== $intent->id)
            || $intent->amount !== RentalPricing::cents($payment->summa)
            || ($intent->metadata->rezervacija_id ?? null) !== (string) $payment->rezervacija_id
            || ($intent->metadata->transaction ?? null) !== $payment->tranzakcijas_numurs) {
            throw new \UnexpectedValueException('PaymentIntent mismatch');
        }
        $charge = $intent->latest_charge;
        if ($charge instanceof Charge && ($charge->livemode !== false || $charge->payment_intent !== $intent->id
            || $charge->currency !== 'eur' || $charge->amount !== $intent->amount)) {
            throw new \UnexpectedValueException('Charge mismatch');
        }
        // Webhook snapshots contain a charge ID. Only the subsequent API retrieval is expanded.
        if (! $snapshot && in_array($intent->status, ['requires_capture', 'succeeded'], true) && ! ($charge instanceof Charge)) {
            throw new \UnexpectedValueException('Missing charge');
        }
    }

    private function eligibleCard(PaymentIntent $intent): bool
    {
        $details = $intent->latest_charge->payment_method_details;

        return ($details->type ?? null) === 'card' && in_array($details->card->wallet->type ?? null, [null, 'google_pay'], true);
    }

    private function commitDecision(Maksajums $payment, PaymentIntent $intent, bool $captured): bool
    {
        $booking = $payment->rezervacija;
        $client = $booking->klients->persona_id;
        $owner = $booking->transportlidzeklis->sniedzejs->persona_id;
        $issued = DB::transaction(function () use ($payment, $booking, $client, $owner, $intent, $captured) {
            $accounts = Persona::whereKey([$client, $owner])->orderBy('persona_id')->lockForUpdate()->get()->keyBy('persona_id');
            $vehicle = Transportlidzeklis::lockForUpdate()->findOrFail($booking->transportlidzeklis_id);
            $locked = Rezervacija::lockForUpdate()->findOrFail($booking->getKey());
            $record = Maksajums::where('sync_token', $payment->sync_token)->lockForUpdate()->findOrFail($payment->getKey());
            // No-shows and paid cancellations keep their invoice and use the case refund.
            if ($locked->apmaksas_statuss === 'apmaksata' && $record->rekins) {
                if ($locked->cancelled_at && $record->stripe_charge_id !== $intent->latest_charge->id) {
                    throw new \UnexpectedValueException('Cancellation charge mismatch');
                }
                if (! $record->refund_status && ! $intent->latest_charge->amount_refunded) {
                    $record->sync_after = null;
                    $record->save();
                }

                return 'existing';
            }

            $valid = $accounts->has([$client, $owner]) && ! AccountRestrictions::block($accounts[$owner])
                && $locked->reservation_status === 'pending_payment' && $record->summa === $locked->kopa_summa
                && $this->eligibleCard($intent) && ! $intent->latest_charge->amount_refunded;
            if ($valid) {
                try {
                    AccountRestrictions::assertAllowed($accounts[$client], Restriction::BOOKING);
                    RentalAvailability::check($vehicle, $locked->sakuma_laiks, $locked->beigu_laiks, $locked);
                } catch (HttpResponseException|HttpExceptionInterface) {
                    $valid = false;
                }
            }

            $record->stripe_charge_id = $intent->latest_charge->id;
            $record->payment_method = $this->eligibleCard($intent)
                ? ($intent->latest_charge->payment_method_details->card->wallet->type ?? 'card') : 'unknown';
            if (! $captured) {
                if (! $valid || $locked->reservation_status !== 'pending_payment') {
                    return 'invalid';
                }
                $record->stripe_status = 'capturing';
                $record->statuss = 'gaida';
                $record->save();

                return 'authorized';
            }

            $record->stripe_status = 'succeeded';
            $record->paid_at ??= now();
            $record->statuss = 'apstiprinats';
            if ($valid && Rezervacija::whereKey($locked->getKey())->pendingPayment()
                ->update(['apmaksas_statuss' => 'apmaksata', 'maksajuma_datums' => today()])) {
                $record->rekins = sprintf('ER-%s-%d', now()->format('YmdHis'), $locked->getKey());
                $record->sync_after = null;
                $record->save();
                if ($deposit = $locked->deposit()->lockForUpdate()->first()) {
                    $deposit->error_code = null;
                    $deposit->transition('paid', amount: $deposit->amount_cents);
                }
                ReservationInvoice::archive($locked, $record);
                // Invoice and signing emails already have dedicated senders.
                RentalNotices::parties($locked->getKey(), 'booking_paid', 'booking_paid', email: false);
                if (Signing::enabled() && $locked->ligums) {
                    RentalNotices::parties($locked->getKey(), 'contract_required', 'contract_required', email: false);
                }

                return 'issued';
            }

            // A capture racing expiry/cancellation must never resurrect the hold.
            $locked->expireIfDue();
            Rezervacija::whereKey($locked->getKey())->pendingPayment()->update(['cancelled_at' => now()]);
            $record->refund_status ??= 'pending';
            $record->save();
            $deposit = $locked->deposit()->lockForUpdate()->first();
            if ($deposit && in_array($deposit->statuss, ['awaiting_payment', 'not_collected'], true)) {
                $deposit->transition('refunding', amount: $deposit->amount_cents, event: 'late_capture');
            }

            return 'invalid';
        }, 3);
        $payment->refresh();
        if ($issued === 'issued') {
            $this->sendReservationInvoiceEmails($booking->refresh(), $payment);
            SigningNotices::paid($booking->getKey());
        }

        return $issued !== 'invalid';
    }

    private function cancel(Maksajums $payment): array
    {
        $intent = $this->gateway->cancel($payment->stripe_intent_id);
        $this->verify($payment, $intent);
        if ($intent->status !== 'canceled') {
            throw new \UnexpectedValueException('Cancellation unconfirmed');
        }
        $this->finishCancelled($payment);

        return ['status' => 'canceled'];
    }

    private function finishCancelled(Maksajums $payment): void
    {
        DB::transaction(function () use ($payment) {
            $booking = Rezervacija::lockForUpdate()->findOrFail($payment->rezervacija_id);
            $booking->expireIfDue();
            Rezervacija::whereKey($booking->getKey())->pendingPayment()->update(['cancelled_at' => now()]);
            DrosibasNauda::closeUnpaid($booking->getKey());
            $payment->stripe_status = 'canceled';
            $payment->statuss = 'atteikts';
            $payment->sync_after = null;
            $payment->save();
        }, 3);
    }

    private function sendReservationInvoiceEmails(Rezervacija $rezervacija, Maksajums $maksajums): void
    {
        $recipients = [
            'client' => $rezervacija->klients?->persona,
            'provider' => $rezervacija->transportlidzeklis?->sniedzejs?->persona,
        ];
        foreach ($recipients as $role => $recipient) {
            if (! $recipient?->epasts) {
                continue;
            }
            try {
                Mail::to($recipient->epasts)->locale($recipient->preferred_locale ?: app()->getLocale())
                    ->send(new ReservationInvoiceMail($rezervacija, $maksajums, $role));
            } catch (\Throwable) {
                Log::warning('Failed to send reservation invoice email.', [
                    'rezervacija_id' => $rezervacija->rezervacija_id,
                    'maksajums_id' => $maksajums->maksajums_id, 'role' => $role,
                ]);
            }
        }
    }
}
