<?php

namespace App\Payments;

use App\Models\Maksajums;
use App\Support\RentalPricing;
use Carbon\CarbonImmutable;
use Stripe\Refund;

class PaymentRefunds
{
    public function __construct(private StripeGateway $gateway) {}

    // Called with a per-payment lease after verifying the captured test intent.
    // The only automatic entitlement is a charge without a valid booking.
    public function reconcile(Maksajums $payment, bool $compensate): void
    {
        $total = RentalPricing::cents($payment->summa);
        $available = $total;
        $pending = false;
        $failed = false;
        foreach ($this->gateway->refunds($payment->stripe_intent_id) as $refund) {
            $this->record($payment, $refund);
            if (in_array($refund->status, ['failed', 'canceled'], true)) {
                $failed = true;

                continue;
            }

            $available -= $refund->amount;
            $pending = $pending || $refund->status !== 'succeeded';
        }

        if ($available < 0) {
            throw new \UnexpectedValueException('Invalid refund total');
        }
        if ($compensate && $available > 0 && ! $pending && ! $failed) {
            $refund = $this->gateway->refund($payment->stripe_intent_id, $available,
                'release-'.$payment->tranzakcijas_numurs.'-'.$available);
            $this->record($payment, $refund);
            if ($refund->amount !== $available) {
                throw new \UnexpectedValueException('Invalid refund amount');
            }
            $failed = in_array($refund->status, ['failed', 'canceled'], true);
            $pending = ! $failed && $refund->status !== 'succeeded';
            if (! $failed) {
                $available = 0;
            }
        }

        $payment->refund_status = match (true) {
            $pending => 'pending',
            $available === 0 => 'succeeded',
            $failed => 'failed',
            $available < $total => 'partial',
            default => null,
        };
        $payment->sync_after = $pending ? now()->addMinutes(2) : null;
        $payment->save();
    }

    private function record(Maksajums $payment, Refund $refund): void
    {
        // Refund does not always have livemode. Verify its parent and charge too.
        if (($refund->livemode ?? false) !== false || $refund->currency !== 'eur'
            || $refund->payment_intent !== $payment->stripe_intent_id || $refund->charge !== $payment->stripe_charge_id
            || ! is_int($refund->amount) || $refund->amount < 1 || $refund->amount > RentalPricing::cents($payment->summa)) {
            throw new \UnexpectedValueException('Refund mismatch');
        }
        $entry = $payment->refunds()->firstOrNew(['stripe_refund_id' => $refund->id]);
        $entry->amount_cents = $refund->amount;
        $entry->status = $refund->status;
        $entry->requested_at = CarbonImmutable::createFromTimestampUTC($refund->created);
        if ($refund->status === 'succeeded') {
            $entry->refunded_at ??= now();
        }
        $entry->save();
    }
}
