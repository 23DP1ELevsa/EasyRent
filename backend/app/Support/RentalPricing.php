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

    public static function checkPaymentAmount(int $cents): void
    {
        abort_if($cents < 50 || $cents > 99999999, 422, __('payment.amount'));
    }

    public function suggestedReturn(Transportlidzeklis $vehicle, CarbonImmutable $start): CarbonImmutable
    {
        if ($vehicle->hourly_rental_enabled) {
            return $start->addHour();
        }
        if ($vehicle->daily_pricing_type === 'fixed') {
            $tomorrow = $start->setTimezone(self::ZONE)->startOfDay()->addDay();

            return $this->cutoff($tomorrow, $vehicle->daily_return_time)->utc();
        }

        return $start->addDay();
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

        $subtotal = self::cents($price) * $units;
        abort_if($subtotal > 9999999999 || $until->year > 9999, 422, __('rental.too_large'));

        $applied = null;
        $settings = $vehicle->only(self::FIELDS);
        $settings['papildu_tarifi'] = $vehicle->papildu_tarifi;
        $settings['discounts_enabled'] = (bool) $vehicle->discounts_enabled;
        $settings['discounts'] = [];
        if ($vehicle->discounts_enabled) {
            foreach ($vehicle->discounts as $rule) {
                $settings['discounts'][] = $rule->toArray();
                if ($seconds >= $rule->minimum_hours * 3600 && $rule->percent > ($applied['percent'] ?? 0)) {
                    $applied = $rule->toArray();
                }
            }
        }
        $percent = $applied['percent'] ?? 0;
        // Round the discount once, half up to a cent, then subtract it.
        $discount = intdiv($subtotal * $percent + 50, 100);
        $rental = $subtotal - $discount;
        self::checkPaymentAmount($rental);
        $deposit = (int) $vehicle->deposit_cents;
        $total = $rental + $deposit;
        self::checkPaymentAmount($total);

        return [
            'settings' => $settings,
            'unit' => $hourly ? 'hour' : 'day',
            'unit_price' => $price,
            'units' => $units,
            'duration_seconds' => $seconds,
            'paid_until' => $until->toIso8601String(),
            'subtotal' => self::euros($subtotal),
            'discount_percent' => $percent,
            'discount_amount' => self::euros($discount),
            'applied_discount' => $applied,
            'rental_total' => self::euros($rental),
            'no_show' => [
                'minutes' => config('rental.no_show_minutes'),
                'percent' => config('rental.no_show_percent'),
                'fee_cents' => intdiv($rental * config('rental.no_show_percent') + 50, 100),
                'deadline' => $start->addMinutes(config('rental.no_show_minutes'))->toISOString(),
            ],
            'deposit_cents' => $deposit,
            'deductible_cents' => $vehicle->deductible_cents,
            'deductible_terms' => Deductible::terms($vehicle->deductible_cents),
            'deposit_terms' => $deposit ? $vehicle->deposit_terms : null,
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
