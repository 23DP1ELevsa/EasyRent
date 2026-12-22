<?php

namespace App\Payments;

use App\Models\DrosibasNauda;
use App\Models\Maksajums;
use App\Models\Pretenzija;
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
        $booking = $payment->rezervacija;
        $combined = $booking->no_show_closed_at || $booking->cancelled_at;
        $source = $combined ? Pretenzija::findOrFail($payment->rezervacija_id) : DrosibasNauda::find($payment->rezervacija_id);
        if (! $source || $source->statuss !== ($combined ? 'settling' : 'refunding') || ! $source->refund_key
            || $source->stripe_refund_id || $this->match($source, $refunds)) {
            return null;
        }
        // Never guess which part of an out-of-band refund was rent. Also avoid
        // replaying an uncertain POST after Stripe's idempotency retention window.
        if ($available !== RentalPricing::cents($payment->summa)
            || $source->refund_started_at->lte(now()->subHours(23))) {
            return null;
        }
        $amount = $this->amount($source);
        $pricing = $booking->pricing_snapshot;
        $valid = match (true) {
            (bool) $booking->cancelled_at => $source->kind === 'cancellation' && $booking->beforeHandover()
                && $booking->apmaksas_statuss === 'apmaksata' && $payment->statuss === 'apstiprinats'
                && $amount === $available && $amount === $source->amount_cents
                && $pricing['total'] === $payment->summa && $booking->kopa_summa === $payment->summa,
            $combined => $source->kind === 'no_show' && $source->awarded_cents !== null
                && $source->awarded_cents <= $pricing['no_show']['fee_cents']
                && $amount === $available - $source->awarded_cents && $amount >= $pricing['deposit_cents'],
            default => $amount <= $source->amount_cents && ! $source->refunded_cents
                && $source->retained_cents <= $source->requested_cents && $pricing['deposit_cents'] === $source->amount_cents,
        };
        if (! $valid || $amount <= 0 || $amount > $available
            || ! $payment->is_test || ! $payment->rekins || ! $payment->paid_at
            || ! Maksajums::whereKey($payment->getKey())->where('sync_token', $payment->sync_token)
                ->where('sync_until', '>', now())->exists()) {
            throw new \UnexpectedValueException('Invalid rental refund');
        }

        try {
            $refund = $this->gateway->refund($payment->stripe_intent_id, $amount,
                'deposit-'.$source->refund_key, $source->refund_key);
        } catch (InvalidRequestException) {
            // A rejected request with no refund ID needs manual review. Network
            // exceptions still propagate and are retried with the persisted key.
            return null;
        }
        if (! $this->match($source, [$refund])) {
            throw new \UnexpectedValueException('Missing refund reference');
        }

        return $refund;
    }

    private function amount(DrosibasNauda|Pretenzija $source): int
    {
        return $source instanceof Pretenzija ? $source->refund_cents : $source->amount_cents - $source->retained_cents;
    }

    private function match(DrosibasNauda|Pretenzija $source, array $refunds): ?Refund
    {
        $found = null;
        foreach ($refunds as $refund) {
            if ($source->stripe_refund_id !== $refund->id
                && (! $source->refund_key || ($refund->metadata->deposit_key ?? null) !== $source->refund_key)) {
                continue;
            }
            if ($found || $refund->amount !== $this->amount($source)
                || ($source->stripe_refund_id && $source->stripe_refund_id !== $refund->id)) {
                throw new \UnexpectedValueException('Rental refund mismatch');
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
            $case = Pretenzija::lockForUpdate()->find($locked->rezervacija_id);
            if ($case?->combinedRefund() && $case->refund_key) {
                // One Stripe refund combines unused rent and the entire deposit.
                $refund = $this->match($case, $refunds);
                if ($case->kind === 'cancellation' && $status === 'succeeded' && $refund?->status !== 'succeeded') {
                    // A manual refund may have returned the whole payment in
                    // several parts. Do not assign those parts a fictitious ID.
                    if ($deposit) {
                        $this->apply($deposit, 'succeeded', $deposit->amount_cents);
                    }
                    $this->updateCase($case, 'succeeded', null);
                } elseif ($refund) {
                    $case->stripe_refund_id = $refund->id;
                    if ($deposit) {
                        $deposit->stripe_refund_id = $refund->id;
                        $this->apply($deposit, $refund->status, $deposit->amount_cents);
                    }
                    $this->updateCase($case, $refund->status, $refund->id);
                } elseif ($case->statuss === 'settling') {
                    $this->updateCase($case, 'manual_review', null);
                    if ($deposit) {
                        $deposit->error_code = 'manual_review';
                        $deposit->transition('refund_failed', event: 'manual_review');
                    }
                }
            } elseif ($deposit) {
                if ($compensate) {
                    $this->apply($deposit, $status, $deposit->amount_cents);
                } elseif ($refund = $this->match($deposit, $refunds)) {
                    $deposit->stripe_refund_id = $refund->id;
                    $this->apply($deposit, $refund->status, $refund->amount);
                    if ($case && $case->awarded_cents !== null) {
                        $this->updateCase($case, $refund->status, $refund->id);
                    }
                } elseif ($status === 'succeeded') {
                    // The entire original payment was returned externally.
                    $deposit->retained_cents = 0;
                    $this->apply($deposit, 'succeeded', $deposit->amount_cents);
                    if ($case?->statuss === 'settling') {
                        $this->updateCase($case, 'manual_review', null);
                    }
                } elseif ($deposit->statuss === 'refunding' || in_array($status, ['partial', 'pending'], true)) {
                    if ($deposit->error_code !== 'manual_review') {
                        $deposit->error_code = 'manual_review';
                        $deposit->transition('refund_failed', event: 'manual_review');
                        if ($case?->statuss === 'settling') {
                            $this->updateCase($case, 'manual_review', null);
                        }
                    }
                }
            }

            $locked->refund_status = $status;
            $locked->sync_after = $status === 'pending' ? now()->addMinutes(2) : null;
            $locked->save();
        }, 3);
    }

    private function updateCase(Pretenzija $case, string $status, ?string $id): void
    {
        $state = match ($status) {
            'succeeded' => 'completed',
            'failed', 'canceled', 'manual_review' => 'refund_failed',
            default => 'settling',
        };
        $case->error_code = $state === 'refund_failed' ? ($status === 'manual_review' ? $status : $state) : null;
        if ($case->statuss !== $state || $case->isDirty('stripe_refund_id')) {
            $case->record($state, $state, details: ['stripe_refund_id' => $id, 'status' => $status]);
        }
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
