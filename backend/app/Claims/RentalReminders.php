<?php

namespace App\Claims;

use App\Models\ParakstitsDokuments;
use App\Models\Pretenzija;
use App\Models\Rezervacija;
use App\Signing\RentalDocument;
use App\Signing\Signing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class RentalReminders
{
    private const TIMES = ['start_24h' => 24, 'start_1h' => 1, 'end_24h' => 24, 'end_1h' => 1];
    private const ACTS = ['handover_required', 'return_required'];

    public static function scheduled(string $event): bool
    {
        return isset(self::TIMES[$event]) || in_array($event, self::ACTS, true);
    }

    private static function active(): Builder
    {
        return Rezervacija::where('apmaksas_statuss', 'apmaksata')
            ->whereNull('cancelled_at')->whereNull('expired_at')
            ->whereNull('no_show_reported_at')->whereNull('no_show_closed_at')
            ->whereNull('return_signed_at');
    }

    public static function run(): void
    {
        self::prioritizeCancellations();
        $now = now()->toImmutable();
        foreach (self::TIMES as $event => $hours) {
            $column = str_starts_with($event, 'start') ? 'sakuma_laiks' : 'beigu_laiks';
            // A reminder expires at the next threshold or at the event itself.
            $after = $hours === 24 ? $now->addHour() : $now;
            $query = self::active()->whereNull('returned_at')
                ->where($column, '>', $after)->where($column, '<=', $now->addHours($hours));
            // Don't repeatedly lock an ineligible rental during the entire catch-up window.
            if ($column === 'sakuma_laiks') {
                $query->whereNull('faktiskais_sakums');
            } else {
                $query->where('sakuma_laiks', '<', $now)
                    ->where(fn ($q) => $q->where('return_required', false)->orWhereNotNull('faktiskais_sakums'));
            }
            self::enqueue($query, $event);
        }

        if (Signing::enabled()) {
            self::enqueue(self::active()->whereNull('faktiskais_sakums')->whereNull('returned_at')
                ->where('sakuma_laiks', '<=', $now->addMinutes(config('signing.early_minutes')))
                ->where('beigu_laiks', '>', $now), 'handover_required');
            self::enqueue(self::active()->whereNotNull('faktiskais_sakums')
                ->where(fn ($q) => $q->whereNotNull('returned_at')->orWhere('beigu_laiks', '<=', $now->addMinutes(30))),
                'return_required');
        }
    }

    private static function enqueue(Builder $query, string $event): void
    {
        // Both recipients are inserted in one transaction. Avoid rescanning
        // completed work even when a return report stays open for days.
        $query->whereNotExists(fn ($q) => $q->from('rental_notices')
            ->whereColumn('rental_notices.rezervacija_id', 'rezervacija.rezervacija_id')->where('reference', $event));
        foreach ($query->select('rezervacija_id')->lazyById(100) as $candidate) {
            DB::transaction(function () use ($candidate, $event) {
                if (self::relevant($candidate->getKey(), $event, true)) {
                    RentalNotices::parties($candidate->getKey(), $event, $event);
                }
            }, 3);
        }
    }

    // Recheck at delivery too. Mail may have waited behind an earlier batch.
    public static function relevant(int $id, string $event, bool $lock = false): bool
    {
        $booking = self::active()->when($lock, fn ($q) => $q->lockForUpdate())->find($id);
        if (! $booking || ($booking->claim?->kind === 'cancellation' && ! $booking->claim->cancellationClosedWithoutRefund())) {
            return false;
        }
        if ($event === 'return_required') {
            return Signing::enabled() && $booking->faktiskais_sakums
                && ($booking->returned_at || $booking->beigu_laiks->lte(now()->addMinutes(30)));
        }
        if ($booking->returned_at || ! $booking->beigu_laiks->isFuture()) {
            return false;
        }
        if ($event === 'handover_required') {
            return Signing::enabled() && ! $booking->faktiskais_sakums
                && $booking->sakuma_laiks->lte(now()->addMinutes(config('signing.early_minutes')))
                && $booking->ligums
                && ParakstitsDokuments::where((new RentalDocument($booking, $booking->ligums))->version())->where('is_demo', true)->exists()
                && ! $booking->transportlidzeklis->rezervacijas()->whereNotNull('faktiskais_sakums')->whereNull('returned_at')->exists();
        }
        $start = str_starts_with($event, 'start');
        $at = ($start ? $booking->sakuma_laiks : $booking->beigu_laiks)->toImmutable();
        $hours = self::TIMES[$event];
        $due = $at->subHours($hours);
        if ($due->isFuture() || $at->lte($hours === 24 ? now()->addHour() : now())) {
            return false;
        }
        if ($start) {
            $paid = $booking->maksajumi()->first()?->paid_at ?? $booking->izveides_datums;

            return ! $booking->faktiskais_sakums && (! $paid || $paid->lte($due));
        }

        return $booking->sakuma_laiks->lt($due) && (! $booking->return_required || $booking->faktiskais_sakums)
            && (! $booking->faktiskais_sakums || $booking->faktiskais_sakums->lte($due));
    }

    private static function prioritizeCancellations(): void
    {
        $pending = Pretenzija::where('kind', 'cancellation')->whereIn('statuss', ['waiting', 'disputed', 'review'])
            ->whereNull('priority_at');
        $due = self::active()->whereNull('faktiskais_sakums')->whereNull('returned_at')
            ->where('sakuma_laiks', '<=', now()->addDay())
            ->whereIn('rezervacija_id', (clone $pending)->select('rezervacija_id'));
        foreach ((clone $due)->select('rezervacija_id')->lazyById(100) as $candidate) {
            DB::transaction(function () use ($candidate, $due, $pending) {
                $booking = (clone $due)->lockForUpdate()->find($candidate->getKey());
                $case = $booking ? (clone $pending)->lockForUpdate()->find($candidate->getKey()) : null;
                if ($case) {
                    // Escalation gives administrators access without preempting
                    // a pending withdrawal or deciding the financial outcome.
                    $case->priority_at = now();
                    $case->record('cancel_priority', $case->statuss);
                }
            }, 3);
        }
    }
}
