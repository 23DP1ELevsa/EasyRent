<?php

namespace App\Support;

use App\Models\DrosibasNauda;
use App\Models\Maksajums;
use App\Models\Pretenzija;
use App\Models\Rezervacija;
use Illuminate\Database\Eloquent\Builder;

final class AdminRentals
{
    public const STATES = ['pending_payment', 'expired', 'cancelled', 'upcoming', 'pickup', 'inUse',
        'overdue', 'received', 'completed', 'no_show_pending', 'no_show', 'uncollected'];
    public const DISPUTES = ['partial', 'disputed', 'review'];

    // Share one predicate between list, counts and filters. Legacy bookings
    // without handover tracking use their scheduled period.
    private const STATE = <<<'SQL'
        CASE
            WHEN no_show_closed_at IS NOT NULL THEN 'no_show'
            WHEN no_show_reported_at IS NOT NULL THEN 'no_show_pending'
            WHEN cancelled_at IS NOT NULL THEN 'cancelled'
            WHEN expired_at IS NOT NULL THEN 'expired'
            WHEN apmaksas_statuss <> 'apmaksata' THEN
                CASE WHEN COALESCE(expires_at, sakuma_laiks) <= ? THEN 'expired' ELSE 'pending_payment' END
            WHEN return_signed_at IS NOT NULL THEN 'completed'
            WHEN returned_at IS NOT NULL THEN 'received'
            WHEN faktiskais_sakums IS NOT NULL THEN
                CASE WHEN beigu_laiks <= ? THEN 'overdue' ELSE 'inUse' END
            WHEN beigu_laiks <= ? THEN
                CASE WHEN return_required THEN 'uncollected' ELSE 'completed' END
            WHEN sakuma_laiks > ? THEN 'upcoming'
            WHEN return_required THEN 'pickup'
            ELSE 'inUse'
        END
        SQL;

    public static function lifecycle(Builder $query, ?string $state = null): Builder
    {
        $times = array_fill(0, 4, now());
        if ($state) {
            $query->whereRaw(self::STATE.' = ?', [...$times, $state]);
        }

        return $query->selectRaw(self::STATE.' AS lifecycle', $times);
    }

    public static function urgent(Builder $cases): Builder
    {
        return $cases->where('kind', 'cancellation')->whereIn('statuss', ['waiting', 'disputed', 'review'])
            ->whereHas('rezervacija', fn ($q) => $q->where('apmaksas_statuss', 'apmaksata')
                ->whereNull('cancelled_at')->whereNull('expired_at')->whereNull('no_show_reported_at')
                ->whereNull('no_show_closed_at')->whereNull('faktiskais_sakums')->whereNull('returned_at')
                ->where('sakuma_laiks', '<=', now()->addDay()));
    }

    public static function conflicts(Builder $query): Builder
    {
        // Overdue possession has no known end. Adjacent periods do not overlap.
        $now = now();
        $live = Rezervacija::blocking()->whereNull('returned_at')->whereNull('return_signed_at')
            ->whereNull('no_show_reported_at')->whereNull('expired_at')
            ->select('rezervacija_id', 'transportlidzeklis_id', 'sakuma_laiks', 'beigu_laiks', 'faktiskais_sakums');

        return $query->blocking()->whereNull('expired_at')->whereNull('no_show_reported_at')
            ->whereNull('faktiskais_sakums')->whereNull('returned_at')
            ->whereNull('return_signed_at')->where('beigu_laiks', '>', $now)
            ->whereExists(fn ($q) => $q->fromSub($live, 'other')
                ->whereColumn('other.transportlidzeklis_id', 'rezervacija.transportlidzeklis_id')
                ->whereColumn('other.rezervacija_id', '<>', 'rezervacija.rezervacija_id')
                ->whereColumn('other.sakuma_laiks', '<', 'rezervacija.beigu_laiks')
                ->where(fn ($q) => $q->whereColumn('other.beigu_laiks', '>', 'rezervacija.sakuma_laiks')
                    ->where('other.beigu_laiks', '>', $now)
                    ->orWhere(fn ($q) => $q->whereNotNull('other.faktiskais_sakums')->where('other.beigu_laiks', '<=', $now))));
    }

    // One refund can affect the payment, claim and deposit. Count the booking once.
    public static function failures(Builder $query, bool $refundOnly): Builder
    {
        $payments = Maksajums::select('rezervacija_id')->where('refund_status', 'failed');
        $deposits = DrosibasNauda::select('rezervacija_id')->where('statuss', 'refund_failed');
        $claims = Pretenzija::select('rezervacija_id')->where('statuss', 'refund_failed');
        if (! $refundOnly) {
            $payments->orWhere('statuss', 'atteikts');
            $deposits->orWhereNotNull('error_code');
            $claims->orWhereNotNull('error_code');
        }

        return $query->whereIn('rezervacija_id', $payments->unionAll($deposits)->unionAll($claims));
    }

    public static function attention(): array
    {
        $claims = Pretenzija::where('statuss', '!=', 'completed')->selectRaw('statuss, COUNT(*) AS total')
            ->groupBy('statuss')->pluck('total', 'statuss');

        return [
            'open_claims' => $claims->sum(),
            'disputes' => $claims->only(self::DISPUTES)->sum(),
            'urgent' => self::urgent(Pretenzija::query())->count(),
            'conflicts' => self::conflicts(Rezervacija::query())->count(),
            'financial_errors' => self::failures(Rezervacija::query(), false)->count(),
            'refund_errors' => self::failures(Rezervacija::query(), true)->count(),
        ];
    }
}
