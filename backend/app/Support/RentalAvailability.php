<?php

namespace App\Support;

use App\Models\Rezervacija;
use App\Models\Transportlidzeklis;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class RentalAvailability
{
    public static function check(Transportlidzeklis $vehicle, CarbonInterface $start, CarbonInterface $end, ?Rezervacija $existing = null): void
    {
        abort_if($vehicle->archived_at || $vehicle->moderation_hidden_at ||
            $vehicle->statuss === 'aiznemts' || (! $existing && $vehicle->statuss !== 'pieejams'), 409, __('app.vehicleUnavailable'));

        $first = $start->toImmutable()->setTimezone(RentalPricing::ZONE)->toDateString();
        $last = $end->toImmutable()->utc()->subSecond()->setTimezone(RentalPricing::ZONE)->toDateString();
        foreach ($vehicle->blocked_dates ?? [] as $day) {
            abort_if($first <= $day && $day <= $last, 409, __('app.vehicleTimeConflict'));
        }

        $conflict = $vehicle->rezervacijas()
            ->when($existing, fn ($query) => $query->whereKeyNot($existing->getKey()))
            ->where('sakuma_laiks', '<', $end)->where('beigu_laiks', '>', $start)
            ->whereNot(fn ($query) => $query->expiredUnpaid())
            ->lockForUpdate()->first(['rezervacija_id']);
        abort_if($conflict, 409, __('app.vehicleTimeConflict'));
    }

    public static function checkBlocks(Transportlidzeklis $vehicle, array $dates): void
    {
        if (! $dates) {
            return;
        }
        $conflict = $vehicle->rezervacijas()->whereNot(fn ($query) => $query->expiredUnpaid())
            ->where(function ($query) use ($dates) {
                foreach ($dates as $date) {
                    $day = CarbonImmutable::parse($date, RentalPricing::ZONE);
                    $query->orWhere(fn ($q) => $q->where('sakuma_laiks', '<', $day->addDay()->utc())
                        ->where('beigu_laiks', '>', $day->utc()));
                }
            })->lockForUpdate()->first(['rezervacija_id']);
        abort_if($conflict, 409, __('app.vehicleTimeConflict'));
    }
}
