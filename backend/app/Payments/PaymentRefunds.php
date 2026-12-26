<?php

namespace App\Payments;

use App\Models\Maksajums;
use App\Support\RentalPricing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Stripe\Refund;

class PaymentRefunds
{
    public function __construct(private StripeGateway $gateway, private DepositRefunds $deposits) {}

    // Called with a per-payment lease after verifying the captured test intent.
    // A canceled/expired charge is compensated in full, never also as a deposit.
    public function reconcile(Maksajums $payment, bool $compensate, int $chargeRefunded): void
    {
        $total = RentalPricing::cents($payment->summa);
        $available = $total;
        $pending = false;
        $failed = false;
        $refunds = [];
        foreach ($this->gateway->refunds($payment->stripe_intent_id) as $refund) {
            $this->record($payment, $refund);
            $refunds[] = $refund;
            if (in_array($refund->status, ['failed', 'canceled'], true)) {
                $failed = true;

                continue;
            }

            $available -= $refund->amount;
            $pending = $pending || $refund->status !== 'succeeded';
        }

        // A newly issued refund may not yet be visible in the list. Never send
        // another request against a higher balance than the charge reports.
        if ($available < 0 || $available > $total - $chargeRefunded) {
            throw new \UnexpectedValueException('Invalid refund total');
        }
        if (! $compensate) {
            $refund = $this->deposits->submit($payment, $refunds, $available);
            if ($refund) {
                $this->record($payment, $refund);
                $refunds[] = $refund;
                if (in_array($refund->status, ['failed', 'canceled'], true)) {
                    $failed = true;
                } else {
                    $available -= $refund->amount;
                    $pending = $pending || $refund->status !== 'succeeded';
                }
            }
        } elseif ($available > 0 && ! $pending && ! $failed) {
            DB::transaction(function () use ($payment) {
                $leased = Maksajums::whereKey($payment->getKey())->where('sync_token', $payment->sync_token)
                    ->lockForUpdate()->first();
                if (! $leased) {
                    throw new PaymentInProgress;
                }
                $leased->sync_until = now()->addSeconds(90);
                $leased->save();
            }, 3);
            $refund = $this->gateway->refund($payment->stripe_intent_id, $available,
                'release-'.$payment->tranzakcijas_numurs.'-'.$available);
            if ($refund->amount !== $available) {
                throw new \UnexpectedValueException('Invalid refund amount');
            }
            $this->record($payment, $refund);
            $failed = in_array($refund->status, ['failed', 'canceled'], true);
            $pending = ! $failed && $refund->status !== 'succeeded';
            if (! $failed) {
                $available = 0;
            }
        }

        // Keep ordinary refund failures visible. A successful replacement deposit
        // refund supersedes its rejected attempt, which remains in the history.
        $replacement = $failed && collect($refunds)->contains(fn (Refund $refund) =>
            $refund->status === 'succeeded' && isset($refund->metadata->deposit_key));
        $status = match (true) {
            $pending => 'pending',
            $available === 0 => 'succeeded',
            $failed && ! $replacement => 'failed',
            $available < $total => 'partial',
            default => null,
        };
        $this->deposits->settle($payment, $refunds, $status, $compensate);
    }

    private function record(Maksajums $payment, Refund $refund): void
    {
        // Refund does not always have livemode. Verify its parent and charge too.
        if (! $refund->id || ($refund->livemode ?? false) !== false || $refund->currency !== 'eur'
            || $refund->payment_intent !== $payment->stripe_intent_id || $refund->charge !== $payment->stripe_charge_id
            || ! in_array($refund->status, ['pending', 'requires_action', 'succeeded', 'failed', 'canceled'], true)
            || ! is_int($refund->amount) || $refund->amount < 1 || $refund->amount > RentalPricing::cents($payment->summa)) {
            throw new \UnexpectedValueException('Refund mismatch');
        }
        $entry = $payment->refunds()->firstOrNew(['stripe_refund_id' => $refund->id]);
        if ($entry->exists && (int) $entry->amount_cents !== $refund->amount) {
            throw new \UnexpectedValueException('Refund changed amount');
        }
        $entry->amount_cents = $refund->amount;
        $entry->status = $refund->status;
        $entry->requested_at = CarbonImmutable::createFromTimestampUTC($refund->created);
        if ($refund->status === 'succeeded') {
            $entry->refunded_at ??= now();
        } else {
            $entry->refunded_at = null;
        }
        $entry->save();
    }
}
