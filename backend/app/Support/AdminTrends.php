<?php

namespace App\Support;

use App\Models\Maksajums;
use App\Models\Persona;
use App\Models\Rezervacija;
use App\Models\StripeRefund;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class AdminTrends
{
    private const MODES = ['test', 'live', 'legacy'];

    // UTC hour buckets keep Riga day boundaries correct across daylight saving
    // transitions without requiring MySQL timezone tables. No individual rows.
    private static function hours(Builder $query, string $column, CarbonImmutable $start, ?string $fallback = null): Builder
    {
        $range = [$start->utc(), now()];
        $query->where(function ($q) use ($column, $range, $fallback) {
            $q->whereBetween($column, $range);
            if ($fallback) {
                $q->orWhere(fn ($q) => $q->whereNull($column)->whereBetween($fallback, $range));
            }
        });
        if ($fallback) {
            $column = "COALESCE($column, $fallback)";
        }

        return $query->selectRaw("SUBSTR(CAST($column AS CHAR(19)), 1, 13) AS bucket")
            ->groupBy('bucket');
    }

    private static function day(string $bucket): string
    {
        return CarbonImmutable::parse($bucket.':00:00', 'UTC')->setTimezone(RentalPricing::ZONE)->toDateString();
    }

    public static function period(int $days): array
    {
        $start = CarbonImmutable::now(RentalPricing::ZONE)->startOfDay()->subDays($days - 1);
        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $start->addDays($i)->toDateString();
            $series[$day] = ['date' => $day, 'registrations' => 0, 'bookings' => 0, 'paid_bookings' => 0,
                'test' => 0, 'live' => 0, 'legacy' => 0];
        }
        foreach ([
            'registrations' => self::hours(Persona::withTrashed(), 'created_at', $start),
            'bookings' => self::hours(Rezervacija::query(), 'izveides_datums', $start),
        ] as $field => $query) {
            foreach ($query->selectRaw('COUNT(*) AS total')->get() as $row) {
                $series[self::day($row->bucket)][$field] += $row->total;
            }
        }

        $money = array_fill_keys(self::MODES, [
            'rental_cents' => 0, 'deposit_cents' => 0, 'refunded_cents' => 0, 'unallocated_cents' => 0,
        ]);
        $mode = "CASE WHEN is_test IS NULL THEN 'legacy' WHEN is_test THEN 'test' ELSE 'live' END AS mode";
        // One payment and at most one deposit per booking. Never join refund
        // attempts into this sum. Captures without an issued booking stay separate.
        $paid = Maksajums::where('maksajums.statuss', 'apstiprinats')
            ->leftJoin('drosibas_nauda AS d', 'd.rezervacija_id', 'maksajums.rezervacija_id');
        $charges = self::hours($paid, 'paid_at', $start, 'maksajums.created_at')
            ->selectRaw("$mode, COUNT(*) AS quantity, SUM(ROUND(summa * 100)) AS cents,
                SUM(CASE WHEN is_test AND rekins IS NULL THEN ROUND(summa * 100) ELSE 0 END) AS unallocated,
                SUM(CASE WHEN is_test IS NULL OR NOT is_test OR rekins IS NOT NULL THEN COALESCE(d.amount_cents, 0) ELSE 0 END) AS deposits")
            ->groupBy('mode')->get();
        foreach ($charges as $row) {
            $day = self::day($row->bucket);
            $series[$day][$row->mode] += $row->quantity;
            if ($row->mode === 'legacy') {
                $series[$day]['paid_bookings'] += $row->quantity;
            }
            $money[$row->mode]['deposit_cents'] += (int) $row->deposits;
            $money[$row->mode]['unallocated_cents'] += (int) $row->unallocated;
            $money[$row->mode]['rental_cents'] += (int) $row->cents - $row->deposits - $row->unallocated;
        }
        $refunds = StripeRefund::join('maksajums', 'maksajums.maksajums_id', 'stripe_refunds.maksajums_id')
            ->where('status', 'succeeded')->whereBetween('refunded_at', [$start->utc(), now()])
            ->selectRaw("$mode, SUM(amount_cents) AS cents")->groupBy('mode')->get();
        foreach ($refunds as $row) {
            $money[$row->mode]['refunded_cents'] = (int) $row->cents;
        }

        return [
            'series' => array_values($series), 'money' => $money,
            'new_registrations' => array_sum(array_column($series, 'registrations')),
        ];
    }
}
