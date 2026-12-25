<?php

namespace App\Claims;

use App\Contracts\RentalAgreement;
use App\Models\DrosibasNauda;
use App\Models\Maksajums;
use App\Models\NomasLigums;
use App\Models\Persona;
use App\Models\Pretenzija;
use App\Models\Rezervacija;
use App\Models\TransportlidzeklaFoto;
use App\Models\Transportlidzeklis;
use App\Payments\StripeGateway;
use App\Payments\StripePayments;
use App\Support\AccountRestrictions;
use App\Support\AdminChanges;
use App\Support\RentalPricing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ClaimWorkflow
{
    private const OWNER = 'pakalpojumu_sniedzejs';
    private const CLIENT = 'klients';
    private const ADMIN = 'administrators';

    private function __construct(
        private readonly Rezervacija $booking,
        private readonly Maksajums $payment,
        private readonly ?DrosibasNauda $deposit,
        private readonly Persona $actor,
    ) {}

    public static function authorize(Persona $actor, Rezervacija $booking): void
    {
        $allowed = match ($actor->loma) {
            self::CLIENT => (int) $actor->klients?->getKey() === (int) $booking->klients_id,
            self::OWNER => (int) $actor->pakalpojumuSniedzejs?->getKey() === (int) $booking->transportlidzeklis->sniedzejs_id,
            self::ADMIN => true,
            default => false,
        };
        abort_unless($allowed && $actor->hasVerifiedEmail(), 403, __('admin.forbidden'));
        if ($actor->loma !== self::ADMIN && ($contract = NomasLigums::find($booking->getKey(), ['nomnieks_id', 'iznomatajs_id']))) {
            $party = $actor->loma === self::CLIENT ? $contract->nomnieks_id : $contract->iznomatajs_id;
            abort_unless((int) $party === (int) $actor->getKey(), 403, __('admin.forbidden'));
        }
    }

    private static function validate(Request $request, string $action, bool $compat): array
    {
        $rules = $compat ? [] : ['revision' => 'required|integer|min:0'];
        if (in_array($action, ['request', 'legacy', 'partial', 'resolve'], true)) {
            $rules['amount'] = ['required', 'numeric', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/D'];
        }
        if ($action === 'request') {
            $rules += [
                'categories' => 'required|array|list|min:1|max:6',
                'damage_amount' => ['sometimes', 'numeric', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/D'],
                'categories.*' => 'distinct|string|in:late,damage,energy,missing,dirt,breach',
                'clause' => 'required|integer|min:1', 'adjustment' => 'nullable|string|max:2000',
            ];
        }
        if (in_array($action, ['cancel_booking', 'contest_cancel', 'grant_cancel', 'deny_cancel'], true)) {
            $rules['reason'] = 'required|string|max:2000';
        } elseif (! in_array($action, ['retry', 'review', 'complete', 'refund', 'request_cancel', 'withdraw_cancel', 'approve_cancel'], true)) {
            $optional = $action === 'accept' || ($compat && $action === 'dispute');
            $rules['reason'] = ($optional ? 'nullable' : 'required').'|string|max:2000';
            if ($action !== 'resolve') {
                $rules['evidence'] = ($action === 'legacy' ? 'required' : 'sometimes').'|array|list|min:1|max:3';
                $rules['evidence.*'] = TransportlidzeklaFoto::fileRules();
            }
        }
        abort_if(array_diff_key($request->all(), $rules), 422);

        return $request->validate($rules, [
            'amount.*' => __('claims.limit'), 'reason.*' => __('deposit.reason'),
            'evidence.*' => __('deposit.evidence'), 'evidence.*.*' => __('deposit.evidence'),
        ]);
    }

    public static function change(Request $request, int $id, string $action, bool $compat = false): void
    {
        $roles = match ($action) {
            'request_cancel', 'withdraw_cancel' => [self::CLIENT],
            'cancel_booking', 'approve_cancel', 'contest_cancel' => [self::OWNER],
            'grant_cancel', 'deny_cancel' => [self::ADMIN],
            'complete', 'refund', 'request', 'legacy', 'no_show' => [self::OWNER],
            'accept', 'partial', 'dispute' => [self::CLIENT],
            'supplement' => [self::OWNER, self::CLIENT],
            'review', 'resolve', 'retry' => [self::ADMIN],
            default => abort(404),
        };
        $source = Rezervacija::findOrFail($id);
        self::authorize($request->user(), $source);
        abort_unless(in_array($request->user()->loma, $roles, true), 403);
        $input = self::validate($request, $action, $compat);
        $payment = DB::transaction(function () use ($request, $id, $source, $roles, $action, $input, $compat) {
            $actor = Persona::lockForUpdate()->findOrFail($request->user()->getKey());
            AccountRestrictions::assertCurrent($request->user(), $actor);
            AccountRestrictions::assertUnblocked($actor);
            abort_unless(in_array($actor->loma, $roles, true), 403);
            $vehicle = Transportlidzeklis::lockForUpdate()->findOrFail($source->transportlidzeklis_id);
            $booking = $vehicle->rezervacijas()->lockForUpdate()->findOrFail($id);
            self::authorize($actor, $booking);
            $payment = $booking->maksajumi()->lockForUpdate()->first();
            $deposit = $booking->deposit()->lockForUpdate()->first();
            $case = $booking->claim()->lockForUpdate()->first();
            $retryCancellation = $action === 'retry' && $case?->kind === 'cancellation' && $booking->cancelled_at;
            abort_unless($booking->apmaksas_statuss === 'apmaksata' && (! $booking->cancelled_at || $retryCancellation) && ! $booking->expired_at
                && $payment?->is_test && $payment->rekins && $payment->paid_at && $payment->stripe_charge_id
                && $payment->stripe_status === 'succeeded' && $payment->currency === 'eur'
                && $payment->summa === $booking->kopa_summa
                && ($deposit?->amount_cents ?? 0) === ($booking->pricing_snapshot['deposit_cents'] ?? 0),
                409, __('deposit.conflict'));

            $workflow = new self($booking, $payment, $deposit, $actor);
            // One case per booking. Keep the revision and all statements if the
            // booking continues after a declined or withdrawn cancellation.
            $previous = $case?->cancellationClosedWithoutRefund() ? $case : null;
            if ($compat) {
                // Older clients cannot bypass the revision check or act on a different amount.
                abort_if($case && ! $previous && $case->kind !== 'legacy', 409, __('deposit.conflict'));
            } else {
                abort_unless((int) $input['revision'] === ($case?->revision ?? 0), 409, __('deposit.conflict'));
            }
            if ($previous) {
                $case = null;
            }
            abort_if($payment->sync_until?->isFuture(), 409, __('deposit.conflict'));
            // Commit the admin audit with the domain history. Any rejected
            // transition rolls back this entry before external reconciliation.
            if ($actor->loma === self::ADMIN) {
                AdminChanges::record($actor, 'rental_'.$action, $compat ? 'deposit' : 'claim', $id,
                    $input['reason'] ?? null, null, null);
            }
            if ($action === 'retry') {
                abort_unless($case || $compat, 409);
                if ($booking->return_signed_at) {
                    ClaimDocuments::inspection($booking);
                }

                return $workflow->retry($case);
            }
            if ($case?->kind === 'cancellation' || in_array($action, [
                'request_cancel', 'withdraw_cancel', 'cancel_booking', 'approve_cancel', 'contest_cancel', 'grant_cancel', 'deny_cancel',
            ], true)) {
                return $workflow->cancellation($action, $input, $case, $previous);
            }
            abort_if($payment->refund_status || $deposit?->refunded_cents, 409, __('deposit.conflict'));
            if ($action === 'complete') {
                abort_unless(! $case && ! $booking->requiresReturn() && $deposit?->statuss === 'paid', 409);
                $deposit->transition('awaiting_return', $actor, event: 'completed');

                return null;
            }
            $inspection = $booking->requiresReturn() && $action !== 'no_show' && $case?->kind !== 'no_show'
                ? ClaimDocuments::inspection($booking) : null;
            if ($action === 'refund') {
                abort_unless(! $case && $deposit?->statuss === 'awaiting_return', 409);

                return $workflow->refund(null);
            }

            $files = $input['evidence'] ?? [];
            $details = array_intersect_key($input, array_flip(['reason', 'adjustment', 'categories', 'clause']));
            $amount = isset($input['amount']) ? RentalPricing::cents((string) $input['amount']) : null;
            if ($action === 'request') {
                $limit = $booking->pricing_snapshot['deductible_cents'] ?? null;
                $capped = $limit !== null && in_array('damage', $details['categories'], true);
                $mixed = $capped && count($details['categories']) > 1;
                abort_unless($mixed === isset($input['damage_amount']), 422, __('claims.limit'));
                if ($capped) {
                    // This is a component of the single claim, never an additional charge.
                    $damage = $mixed ? RentalPricing::cents((string) $input['damage_amount']) : $amount;
                    abort_if($damage <= 0 || $damage > $limit || ($mixed && $damage >= $amount), 422, __('claims.limit'));
                    $details['damage_cents'] = $damage;
                }
            }
            if (in_array($action, ['request', 'legacy', 'no_show'], true)) {
                abort_if($case, 409, __('deposit.conflict'));
                $workflow->open($action, $details, $files, $amount, $inspection, $previous);

                return null;
            }
            abort_unless($case, 409);

            return $workflow->respond($case, $action, $details, $files, $amount, $compat);
        }, 3);

        if ($payment) {
            try {
                app(StripePayments::class)->sync($payment, readRefunds: true);
            } catch (\Throwable $e) {
                logger()->warning('Refund deferred to payments:reconcile', ['booking' => $id, 'type' => $e::class]);
            }
        }
    }

    private function newCase(string $kind, ?Pretenzija $previous): Pretenzija
    {
        $case = $previous ?? new Pretenzija;
        $case->rezervacija_id = $this->booking->getKey();
        $case->revision ??= 0;
        $case->created_at = now();
        $case->kind = $kind;
        $case->withdrawn_at = null;

        return $case;
    }

    private function cancellation(string $action, array $input, ?Pretenzija $case, ?Pretenzija $previous): ?Maksajums
    {
        $booking = $this->booking;
        $total = RentalPricing::cents($this->payment->summa);
        $details = array_intersect_key($input, ['reason' => true]);
        if ($case) {
            abort_unless($case->kind === 'cancellation' && $case->amount_cents === $total, 409);
            if ($action === 'withdraw_cancel') {
                abort_unless($case->statuss === 'waiting' && $booking->beforeHandover(), 409, __('deposit.conflict'));
                $case->withdrawn_at = now();
                $case->record('cancel_withdrawn', 'completed', $this->actor);

                return null;
            }
            // A dispute can still be closed without moving money if Stripe has
            // changed since the request, or a legacy pickup time has passed.
            if (in_array($action, ['review', 'supplement'], true)) {
                return $this->respond($case, $action, $details, $input['evidence'] ?? [], null, false);
            }
            if ($action === 'contest_cancel' && $case->statuss === 'waiting') {
                $case->record('disputed', 'disputed', $this->actor, $details);

                return null;
            }
            if ($action === 'deny_cancel' && $case->statuss === 'review') {
                $case->record('cancel_denied', 'completed', $this->actor, $details);

                return null;
            }
            abort_unless(($action === 'approve_cancel' && $case->statuss === 'waiting')
                || ($action === 'grant_cancel' && $case->statuss === 'review'), 409);
        }

        abort_unless($booking->beforeHandover() && $this->payment->stripe_intent_id && ! $this->payment->refund_status
            && $this->payment->statuss === 'apstiprinats' && ! $this->payment->refunds()->exists()
            && (! $this->deposit || ($this->deposit->statuss === 'paid' && ! $this->deposit->refunded_cents))
            && ($booking->pricing_snapshot['total'] ?? null) === $this->payment->summa, 409, __('deposit.conflict'));
        if (! $case) {
            abort_unless(in_array($action, ['request_cancel', 'cancel_booking'], true), 409);
            $case = $this->newCase('cancellation', $previous);
            $case->amount_cents = $total;
            if ($action === 'request_cancel') {
                $case->record('cancel_requested', 'waiting', $this->actor, ['amount_cents' => $total]);

                return null;
            }
        }

        $booking->cancelled_at = now();
        $booking->saveOrFail();
        $case->refund_cents = $total;
        $case->record('booking_cancelled', 'settling', $this->actor, $details + ['refund_cents' => $total]);

        return $this->refund($case);
    }

    private function reportNoShow(): int
    {
        $id = $this->booking->getKey();
        abort_unless($this->booking->return_required && ! $this->booking->faktiskais_sakums && ! $this->booking->returned_at
            && (! $this->deposit || $this->deposit->statuss === 'paid'), 409);
        $terms = $this->booking->pricing_snapshot['no_show'] ?? null;
        abort_unless($terms && $this->booking->sakuma_laiks->copy()->addMinutes($terms['minutes'])->lte(now()), 409);
        $facts = RentalAgreement::snapshot(NomasLigums::findOrFail($id))['facts'];
        abort_unless($this->booking->sakuma_laiks->eq($facts['start']) && $this->booking->beigu_laiks->eq($facts['end'])
            && collect($facts['pricing']['no_show'] ?? [])->sortKeys()->all() === collect($terms)->sortKeys()->all()
            && $facts['pricing']['total'] === $this->payment->summa, 409);
        // Do not attribute a missed pickup to a client if the vehicle was unavailable.
        abort_if($this->booking->transportlidzeklis->rezervacijas()->whereKeyNot($id)->whereNotNull('faktiskais_sakums')
            ->where('faktiskais_sakums', '<', $this->booking->beigu_laiks)
            ->where(fn ($q) => $q->whereNull('returned_at')->orWhere('returned_at', '>', $this->booking->sakuma_laiks))
            ->lockForUpdate()->first(), 409, __('app.vehicleTimeConflict'));
        $this->booking->no_show_reported_at = now();
        $this->booking->saveOrFail();

        return $terms['fee_cents'];
    }

    private function open(string $action, array $details, array $files, ?int $amount, ?array $inspection, ?Pretenzija $previous): void
    {
        $case = $this->newCase($action, $previous);
        if ($action === 'no_show') {
            $amount = $this->reportNoShow();
        } else {
            abort_unless(! $this->deposit || $this->deposit->statuss === 'awaiting_return', 409);
            abort_unless($amount > 0, 422, __('claims.limit'));
            if ($action === 'legacy') {
                abort_unless(! $this->booking->requiresReturn() && $this->deposit, 409);
                abort_if($amount > $this->deposit->amount_cents, 422, __('deposit.limit'));
                foreach ($files as $file) {
                    $this->deposit->evidence()->create(['mime_type' => $file->getMimeType(), 'content' => base64_encode($file->getContent())]);
                }
                $files = [];
            } else {
                abort_unless($inspection, 409);
                $owner = $inspection['inspection']['owner'];
                abort_unless(isset($inspection['clauses'][$details['clause']]), 422);
                if (isset($owner['claimAmount']) && RentalPricing::cents($owner['claimAmount']) !== $amount) {
                    abort_unless(filled($details['adjustment'] ?? null), 422, __('claims.adjustment'));
                }
                $case->clause = $details['clause'];
                $case->categories = $details['categories'];
            }
            if ($this->deposit) {
                $this->deposit->requested_cents = min($amount, $this->deposit->amount_cents);
                $this->deposit->transition('requested', $this->actor, $this->deposit->requested_cents, $details['reason']);
            }
        }
        $case->amount_cents = $amount;
        $case->record($action === 'no_show' ? 'no_show' : 'requested', 'waiting', $this->actor, $details + ['amount_cents' => $amount], $files);
    }

    private function respond(Pretenzija $case, string $action, array $details, array $files, ?int $amount, bool $compat): ?Maksajums
    {
        abort_unless(in_array($case->statuss, ['waiting', 'partial', 'disputed', 'review'], true), 409);
        $noShow = $case->kind === 'no_show';
        if ($action === 'supplement') {
            abort_if($case->revision >= 50, 422);
            $case->record('supplement', $case->statuss, $this->actor, $details, $files);

            return null;
        }
        if (in_array($action, ['accept', 'partial', 'dispute'], true)) {
            abort_unless($case->statuss === 'waiting', 409);
            if ($action !== 'accept') {
                if ($action === 'partial') {
                    abort_unless($amount > 0 && $amount < $case->amount_cents, 422, __('claims.limit'));
                    $case->proposed_cents = $details['amount_cents'] = $amount;
                }
                $state = $action === 'partial' ? 'partial' : 'disputed';
                $case->record($state, $state, $this->actor, $details, $files);
                if ($this->deposit && ! $noShow) {
                    $this->deposit->transition('disputed', $this->actor, $amount ?? $this->deposit->requested_cents, $details['reason'] ?? null);
                }

                return null;
            }
            $amount = $case->amount_cents;
        } else {
            if ($action === 'review') {
                abort_unless($case->canReview(), 409);
                $case->record('review', 'review', $this->actor);

                return null;
            }
            abort_unless($action === 'resolve' && ($case->statuss === 'review'
                || ($compat && $case->statuss === 'disputed')), 409);
            abort_unless($amount <= $case->amount_cents, 422, __('claims.limit'));
        }

        return $this->settle($case, $action, $details, $files, $amount);
    }

    private function settle(Pretenzija $case, string $action, array $details, array $files, int $amount): ?Maksajums
    {
        $noShow = $case->kind === 'no_show';
        $case->awarded_cents = $amount;
        $case->balance_cents = $noShow ? 0 : max(0, $amount - ($this->deposit?->amount_cents ?? 0));
        $case->refund_cents = $noShow ? RentalPricing::cents($this->payment->summa) - $amount
            : max(0, ($this->deposit?->amount_cents ?? 0) - $amount);
        $case->record($action, 'decided', $this->actor, $details + ['amount_cents' => $amount], $files);
        if ($noShow) {
            abort_if($this->booking->faktiskais_sakums || $this->booking->no_show_closed_at || ! $this->booking->no_show_reported_at, 409);
            $this->booking->no_show_closed_at = now();
            $this->booking->saveOrFail();
        }
        if ($this->deposit) {
            abort_unless($noShow ? $this->deposit->statuss === 'paid' : in_array($this->deposit->statuss, ['requested', 'disputed'], true), 409);
            $this->deposit->retained_cents = $noShow ? 0 : min($amount, $this->deposit->amount_cents);
            $this->deposit->transition($this->deposit->statuss, $this->actor, $this->deposit->retained_cents, $details['reason'] ?? null, $action);
        }
        $case->record('settling', 'settling', details: ['refund_cents' => $case->refund_cents, 'balance_cents' => $case->balance_cents]);
        if (! $case->refund_cents) {
            $this->deposit?->transition('retained', $this->actor, $this->deposit->retained_cents);
            $case->record('completed', 'completed');

            return null;
        }

        return $this->refund($case);
    }

    private function retry(?Pretenzija $case): Maksajums
    {
        $source = $case?->combinedRefund() ? $case : $this->deposit;
        abort_unless((! $case || $case->statuss === 'refund_failed') && $source?->error_code === 'refund_failed'
            && $source->stripe_refund_id && $this->payment->refunds()->whereKey($source->stripe_refund_id)
                ->whereIn('status', ['failed', 'canceled'])->exists(), 409, __('deposit.conflict'));
        if ($case) {
            $case->error_code = null;
            $case->record('retry', 'settling', $this->actor);
        }

        return $this->refund($case, true);
    }

    private function refund(?Pretenzija $case, bool $retry = false): Maksajums
    {
        abort_if($this->deposit?->refunded_cents, 409, __('deposit.conflict'));
        abort_unless(StripeGateway::configured(), 503, __('payment.configuration'));
        $source = $case?->combinedRefund() ? $case : $this->deposit;
        $source->refund_key = (string) Str::uuid();
        $source->refund_started_at = now();
        $source->stripe_refund_id = null;
        $source->error_code = null;
        $source->saveOrFail();
        if ($this->deposit) {
            $this->deposit->stripe_refund_id = null;
            $this->deposit->error_code = null;
            $this->deposit->transition('refunding', $this->actor, $this->deposit->amount_cents - $this->deposit->retained_cents,
                event: $retry ? 'retry' : 'refunding');
        }
        $this->payment->refund_status = 'pending';
        $this->payment->sync_after = now();
        $this->payment->saveOrFail();

        return $this->payment;
    }
}
