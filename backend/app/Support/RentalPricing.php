<?php

namespace App\Support;

use App\Models\Transportlidzeklis;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class RentalPricing
{
    public const ZONE = 'Europe/Riga';

    public const FIELDS = ['dienas_nomas_cena', 'hourly_rental_enabled', 'hourly_price',
        'max_hourly_duration', 'daily_pricing_type', 'daily_return_time'];

    public static function cents(string $amount): int
    {
        if (! preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $amount)) {
            throw new \InvalidArgumentException('Invalid EUR amount');
        }
        [$whole, $fraction] = explode('.', $amount.'.');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    public static function euros(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }

    public function quote(Transportlidzeklis $vehicle, CarbonInterface $from, CarbonInterface $to): array
    {
        $start = $from->toImmutable()->utc();
        $end = $to->toImmutable()->utc();
        $seconds = $end->timestamp - $start->timestamp;
        abort_if($seconds <= 0, 422, __('app.bookingEndAfterStart'));
        $hourly = $vehicle->hourly_rental_enabled && $seconds <= $vehicle->max_hourly_duration * 3600;
        $price = $hourly ? $vehicle->hourly_price : $vehicle->dienas_nomas_cena;

        if (! $hourly && $vehicle->daily_pricing_type === 'fixed') {
            [$units, $until] = $this->calendarDays($start, $end, $vehicle->daily_return_time);
        } else {
            $period = $hourly ? 3600 : 86400;
            $units = intdiv($seconds - 1, $period) + 1;
            $until = $start->addSeconds($units * $period);
        }

        $total = self::cents($price) * $units;
        abort_if($total > 9999999999 || $until->year > 9999, 422, __('rental.too_large'));

        return [
            'settings' => $vehicle->only(self::FIELDS),
            'unit' => $hourly ? 'hour' : 'day',
            'unit_price' => $price,
            'units' => $units,
            'duration_seconds' => $seconds,
            'paid_until' => $until->toIso8601String(),
            'total' => self::euros($total),
        ];
    }

    private function calendarDays(CarbonImmutable $start, CarbonImmutable $end, string $time): array
    {
        $first = $start->setTimezone(self::ZONE)->startOfDay();
        $date = $end->setTimezone(self::ZONE)->startOfDay()->max($first->addDay());
        $until = $this->cutoff($date, $time);
        if ($end > $until) {
            $date = $date->addDay();
            $until = $this->cutoff($date, $time);
        }

        return [$first->diff($date)->days, $until->utc()];
    }

    private function cutoff(CarbonImmutable $date, string $time): CarbonImmutable
    {
        // PHP moves a missing spring time forward by the gap. Prefer the later
        // occurrence in autumn so the repeated wall time never costs an extra day.
        $cutoff = $date->setTimeFromTimeString($time);
        $later = $cutoff->utc()->addHour()->setTimezone(self::ZONE);

        return $later->format('H:i') === $cutoff->format('H:i') ? $later : $cutoff;
    }
}
