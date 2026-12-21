<?php

namespace App\Payments;

use App\Models\DrosibasNauda;
use App\Models\Maksajums;
use App\Support\RentalPricing;
use Illuminate\Support\Facades\DB;
use Stripe\Exception\InvalidRequestException;
use Stripe\Refund;

final class DepositRefunds
{
    public function __construct(private StripeGateway $gateway) {}

    /** A refund decision was committed before acquiring the payment sync lease.
     * Always look for its metadata first, including after an ambiguous timeout. */
    public function submit(Maksajums $payment, array $refunds, int $available): ?Refund
    {
        $deposit = DrosibasNauda::find($payment->rezervacija_id);
        if (! $deposit || $deposit->statuss !== 'refunding' || ! $deposit->refund_key
            || $deposit->stripe_refund_id || $this->match($deposit, $refunds)) {
            return null;
        }
        // Never guess which part of an out-of-band refund was rent. Also avoid
        // replaying an uncertain POST after Stripe's idempotency retention window.
        if ($available !== RentalPricing::cents($payment->summa)
            || $deposit->refund_started_at->lte(now()->subHours(23))) {
            return null;
        }
        $amount = $deposit->amount_cents - $deposit->retained_cents;
        if ($amount <= 0 || $amount > $available || $amount > $deposit->amount_cents
            || $deposit->refunded_cents || $deposit->retained_cents > $deposit->requested_cents
            || ! $payment->is_test || ! $payment->rekins || ! $payment->paid_at
            || $payment->rezervacija->pricing_snapshot['deposit_cents'] !== $deposit->amount_cents
            || ! Maksajums::whereKey($payment->getKey())->where('sync_token', $payment->sync_token)
                ->where('sync_until', '>', now())->exists()) {
            throw new \UnexpectedValueException('Invalid deposit refund');
        }

        try {
            $refund = $this->gateway->refund($payment->stripe_intent_id, $amount,
                'deposit-'.$deposit->refund_key, $deposit->refund_key);
        } catch (InvalidRequestException) {
            // A rejected request with no refund ID needs manual review. Network
            // exceptions still propagate and are retried with the persisted key.
            return null;
        }
        if (! $this->match($deposit, [$refund])) {
            throw new \UnexpectedValueException('Missing deposit reference');
        }

        return $refund;
    }

    private function match(DrosibasNauda $deposit, array $refunds): ?Refund
    {
        $found = null;
        foreach ($refunds as $refund) {
            if ($deposit->stripe_refund_id !== $refund->id
                && (! $deposit->refund_key || ($refund->metadata->deposit_key ?? null) !== $deposit->refund_key)) {
                continue;
            }
            if ($found || $refund->amount !== $deposit->amount_cents - $deposit->retained_cents
                || ($deposit->stripe_refund_id && $deposit->stripe_refund_id !== $refund->id)) {
                throw new \UnexpectedValueException('Deposit refund mismatch');
            }
            $found = $refund;
        }

        return $found;
    }

    public function settle(Maksajums $payment, array $refunds, ?string $status, bool $compensate): void
    {
        DB::transaction(function () use ($payment, $refunds, $status, $compensate) {
            $locked = Maksajums::where('sync_token', $payment->sync_token)->lockForUpdate()->findOrFail($payment->getKey());
            $deposit = DrosibasNauda::lockForUpdate()->find($locked->rezervacija_id);
            if ($deposit) {
                if ($compensate) {
                    $this->apply($deposit, $status, $deposit->amount_cents);
                } elseif ($refund = $this->match($deposit, $refunds)) {
                    $deposit->stripe_refund_id = $refund->id;
                    $this->apply($deposit, $refund->status, $refund->amount);
                } elseif ($status === 'succeeded') {
                    // The entire original payment was returned externally.
                    $deposit->retained_cents = 0;
                    $this->apply($deposit, 'succeeded', $deposit->amount_cents);
                } elseif ($deposit->statuss === 'refunding' || in_array($status, ['partial', 'pending'], true)) {
                    if ($deposit->error_code !== 'manual_review') {
                        $deposit->error_code = 'manual_review';
                        $deposit->transition('refund_failed', event: 'manual_review');
                    }
                }
            }

            $locked->refund_status = $status;
            $locked->sync_after = $status === 'pending' ? now()->addMinutes(2) : null;
            $locked->save();
        }, 3);
    }

    private function apply(DrosibasNauda $deposit, ?string $status, int $amount): void
    {
        $state = match ($status) {
            'succeeded' => $amount === $deposit->amount_cents ? 'refunded' : 'partially_refunded',
            'canceled', 'failed', 'partial' => 'refund_failed',
            default => 'refunding',
        };
        $deposit->refunded_cents = $status === 'succeeded' ? $amount : 0;
        $deposit->error_code = $state === 'refund_failed' ? 'refund_failed' : null;
        if ($state !== $deposit->statuss || $deposit->isDirty('stripe_refund_id')) {
            $deposit->transition($state, amount: $amount);
        } else {
            $deposit->save();
        }
    }
}
