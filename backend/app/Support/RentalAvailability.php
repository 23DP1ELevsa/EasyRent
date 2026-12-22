<?php

namespace App\Support;

use App\Models\Rezervacija;
use App\Models\Transportlidzeklis;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class RentalAvailability
{
    public static function checkStart(CarbonInterface $start): void
    {
        $minutes = config('rental.hold_minutes');
        abort_if($start < now()->startOfSecond()->addMinutes($minutes), 422, __('rental.lead_time', ['minutes' => $minutes]));
    }

    public static function overlapping(HasMany $periods, CarbonInterface $start, CarbonInterface $end): HasMany
    {
        $until = $end->toImmutable()->utc();
        $booking = $periods->getRelated() instanceof Rezervacija;

        return $periods->where(fn ($q) => $q->where('sakuma_laiks', '<', $until)
            ->when($booking, fn ($q) => $q->orWhere('faktiskais_sakums', '<', $until)))
            ->when($booking, fn ($q) => $q->occupiedAfter($start->toImmutable()->utc()),
                fn ($q) => $q->where('beigu_laiks', '>', $start->toImmutable()->utc()));
    }

    public static function check(Transportlidzeklis $vehicle, CarbonInterface $start, CarbonInterface $end, ?Rezervacija $existing = null): void
    {
        abort_if($vehicle->archived_at || $vehicle->moderation_hidden_at ||
            $vehicle->statuss === 'aiznemts' || (! $existing && $vehicle->statuss !== 'pieejams'), 409, __('app.vehicleUnavailable'));

        self::checkPeriod($vehicle, $start, $end, $existing);
    }

    public static function checkPeriod(Transportlidzeklis $vehicle, CarbonInterface $start, CarbonInterface $end, ?Rezervacija $existing = null, ?int $blockId = null): void
    {
        $first = $start->toImmutable()->setTimezone(RentalPricing::ZONE)->toDateString();
        $last = $end->toImmutable()->utc()->subSecond()->setTimezone(RentalPricing::ZONE)->toDateString();
        foreach ($vehicle->blocked_dates ?? [] as $day) {
            abort_if($first <= $day && $day <= $last, 409, __('app.vehicleTimeConflict'));
        }

        $block = self::overlapping($vehicle->blocks(), $start, $end)
            ->when($blockId, fn ($query) => $query->whereKeyNot($blockId))
            ->lockForUpdate()->first(['id']);
        abort_if($block, 409, __('app.vehicleTimeConflict'));

        $conflict = self::overlapping($vehicle->rezervacijas(), $start, $end)
            ->when($existing, fn ($query) => $query->whereKeyNot($existing->getKey()))
            ->blocking()
            ->lockForUpdate()->first(['rezervacija_id']);
        abort_if($conflict, 409, __('app.vehicleTimeConflict'));
    }

    public static function checkBlocks(Transportlidzeklis $vehicle, array $dates): void
    {
        if (! $dates) {
            return;
        }
        $overlap = function ($query) use ($dates) {
            $booking = $query->getModel() instanceof Rezervacija;
            foreach ($dates as $date) {
                $day = CarbonImmutable::parse($date, RentalPricing::ZONE);
                $query->orWhere(fn ($q) => $q->where('sakuma_laiks', '<', $day->addDay()->utc())
                    ->when($booking, fn ($q) => $q->occupiedAfter($day->utc()),
                        fn ($q) => $q->where('beigu_laiks', '>', $day->utc())));
            }
        };
        abort_if($vehicle->blocks()->where($overlap)->lockForUpdate()->first(['id'])
            || $vehicle->rezervacijas()->blocking()->where($overlap)->lockForUpdate()->first(['rezervacija_id']),
            409, __('app.vehicleTimeConflict'));
    }
}
