<?php

namespace App\Support;

use App\Models\Rezervacija;
use App\Models\Transportlidzeklis;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;

final class RentalAvailability
{
    public const LAST_MINUTE = 253402214400000;

    public static function period(Request $request, bool $optional = false): ?array
    {
        if ($optional && ! $request->exists('start') && ! $request->exists('end')) {
            return null;
        }

        // The public calendar and search use UTC milliseconds at minute precision.
        $rules = ['required', 'integer', 'min:0', 'max:'.self::LAST_MINUTE, 'multiple_of:60000'];
        $data = $request->validate(['start' => $rules, 'end' => [...$rules, 'gt:start']], [
            'start.*' => __('rental.time'), 'end.*' => __('app.bookingEndAfterStart'),
        ]);

        return [CarbonImmutable::createFromTimestampMsUTC($data['start']), CarbonImmutable::createFromTimestampMsUTC($data['end'])];
    }

    public static function earliestPickup(?CarbonInterface $now = null): CarbonImmutable
    {
        return ($now ?? now())->toImmutable()->utc()->startOfSecond()->addMinutes(config('rental.hold_minutes'));
    }

    public static function checkStart(CarbonInterface $start): void
    {
        $minutes = config('rental.hold_minutes');
        abort_if($start < self::earliestPickup(), 422, __('rental.lead_time', ['minutes' => $minutes]));
    }

    public static function overlapping(Builder|HasMany $periods, CarbonInterface $start, CarbonInterface $end, bool $inclusiveStart = false): Builder|HasMany
    {
        $from = $start->toImmutable()->utc();
        $until = $end->toImmutable()->utc();
        $booking = $periods->getModel() instanceof Rezervacija;
        $operator = $inclusiveStart ? '<=' : '<';

        return $periods->where(fn ($q) => $q->where('sakuma_laiks', $operator, $until)
            ->when($booking, fn ($q) => $q->orWhere('faktiskais_sakums', $operator, $until)))
            ->when($booking, fn ($q) => $q->occupiedAfter($from), fn ($q) => $q->where('beigu_laiks', '>', $from));
    }

    public static function conflicts(Builder|HasMany $periods, CarbonInterface $start, CarbonInterface $end, bool $inclusiveStart = false): Builder|HasMany
    {
        if ($periods->getModel() instanceof Rezervacija) {
            $periods->blocking();
        }

        return self::overlapping($periods, $start, $end, $inclusiveStart);
    }

    public static function withoutConflicts(Builder $query, CarbonInterface $start, CarbonInterface $end): Builder
    {
        return $query->whereDoesntHave('rezervacijas', fn ($periods) => self::conflicts($periods, $start, $end))
            ->whereDoesntHave('blocks', fn ($periods) => self::conflicts($periods, $start, $end));
    }

    public static function withCurrentOccupancy(Builder $query, CarbonInterface $now): Builder
    {
        return $query->withExists(['rezervacijas as occupied_now' => fn ($periods) => self::conflicts($periods, $now, $now, true)])
            ->withMax(['blocks as blocked_until' => fn ($periods) => self::conflicts($periods, $now, $now, true)], 'beigu_laiks')
            ->withCasts(['blocked_until' => 'datetime']);
    }

    public static function exposeCurrent(Transportlidzeklis $vehicle, CarbonInterface $now): void
    {
        $vehicle->setAttribute('available_now', $vehicle->isPublished() && ! $vehicle->occupied_now
            && ! $vehicle->blocked_until && ! $vehicle->moderation_hidden_at
            && ! self::hasBlockedDates($vehicle, $now, $now->copy()->addSecond()));
        $vehicle->offsetUnset('occupied_now');
    }

    private static function dateBounds(CarbonInterface $start, CarbonInterface $end): array
    {
        return [$start->toImmutable()->setTimezone(RentalPricing::ZONE)->toDateString(),
            $end->toImmutable()->utc()->subMicrosecond()->setTimezone(RentalPricing::ZONE)->toDateString()];
    }

    public static function hasBlockedDates(Transportlidzeklis $vehicle, CarbonInterface $start, CarbonInterface $end): bool
    {
        $dates = $vehicle->blocked_dates;
        if (! $dates) {
            return false;
        }
        [$first, $last] = self::dateBounds($start, $end);
        foreach ($dates as $date) {
            if ($first <= $date && $date <= $last) {
                return true;
            }
        }

        return false;
    }

    private static function dayBounds(string $date): array
    {
        $day = CarbonImmutable::parse($date, RentalPricing::ZONE);

        return [$day, $day->addDay()];
    }

    public static function blockedDays(Transportlidzeklis $vehicle, CarbonInterface $start, CarbonInterface $end): iterable
    {
        [$first, $last] = self::dateBounds($start, $end);
        foreach ($vehicle->blocked_dates ?? [] as $date) {
            if ($first <= $date && $date <= $last) {
                yield $date => self::dayBounds($date);
            }
        }
    }

    public static function check(Transportlidzeklis $vehicle, CarbonInterface $start, CarbonInterface $end, ?Rezervacija $existing = null): void
    {
        abort_if($vehicle->archived_at || $vehicle->moderation_hidden_at ||
            (! $existing && ! $vehicle->isPublished()), 409, __('app.vehicleUnavailable'));

        self::checkPeriod($vehicle, $start, $end, $existing);
    }

    public static function checkPeriod(Transportlidzeklis $vehicle, CarbonInterface $start, CarbonInterface $end, ?Rezervacija $existing = null, ?int $blockId = null, bool $lock = true): void
    {
        abort_if(self::hasBlockedDates($vehicle, $start, $end), 409, __('app.vehicleTimeConflict'));

        $block = self::conflicts($vehicle->blocks(), $start, $end)
            ->when($blockId, fn ($query) => $query->whereKeyNot($blockId))
            ->when($lock, fn ($query) => $query->lockForUpdate())->first(['id']);
        abort_if($block, 409, __('app.vehicleTimeConflict'));

        $conflict = self::conflicts($vehicle->rezervacijas(), $start, $end)
            ->when($existing, fn ($query) => $query->whereKeyNot($existing->getKey()))
            ->when($lock, fn ($query) => $query->lockForUpdate())->first(['rezervacija_id']);
        abort_if($conflict, 409, __('app.vehicleTimeConflict'));
    }

    public static function checkBlocks(Transportlidzeklis $vehicle, array $dates): void
    {
        if (! $dates) {
            return;
        }
        $overlap = function (Builder $query) use ($dates) {
            foreach ($dates as $date) {
                [$start, $end] = self::dayBounds($date);
                $query->orWhere(fn ($q) => self::overlapping($q, $start, $end));
            }
        };
        abort_if($vehicle->blocks()->where($overlap)->lockForUpdate()->first(['id'])
            || $vehicle->rezervacijas()->blocking()->where($overlap)->lockForUpdate()->first(['rezervacija_id']),
            409, __('app.vehicleTimeConflict'));
    }

    // Events are sorted by start and can overlap. Endpoints are UTC milliseconds.
    public static function freeIntervals(array $events, int $start, int $end): iterable
    {
        $cursor = $start;
        foreach ($events as $event) {
            if ($event['start'] >= $end || $cursor >= $end) {
                break;
            }
            if ($event['start'] > $cursor) {
                yield [$cursor, $event['start']];
            }
            $cursor = max($cursor, $event['end']);
        }
        if ($cursor < $end) {
            yield [$cursor, $end];
        }
    }
}
