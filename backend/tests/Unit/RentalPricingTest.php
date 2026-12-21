<?php

namespace Tests\Unit;

use App\Models\NomasAtlaide;
use App\Models\Transportlidzeklis;
use App\Support\RentalPricing;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RentalPricingTest extends TestCase
{
    public static function discounts(): array
    {
        return [
            'one second short' => [7199, 'hour', 2, '30.10', 0, '0.00', '30.10'],
            'exact hours' => [7200, 'hour', 2, '30.10', 10, '3.01', '27.09'],
            'half cent rounds up' => [10800, 'hour', 3, '45.15', 10, '4.52', '40.63'],
            'hourly to daily' => [10801, 'day', 1, '50.00', 10, '5.00', '45.00'],
            'lower later rate' => [86400, 'day', 1, '50.00', 10, '5.00', '45.00'],
            '70 hours billed as three days' => [70 * 3600, 'day', 3, '150.00', 10, '15.00', '135.00'],
            'exact days without stacking' => [72 * 3600, 'day', 3, '150.00', 15, '22.50', '127.50'],
        ];
    }

    #[DataProvider('discounts')]
    public function test_discount_uses_elapsed_seconds(int $seconds, string $unit, int $units, string $subtotal,
        int $percent, string $amount, string $total): void
    {
        $vehicle = new Transportlidzeklis([
            'dienas_nomas_cena' => '50.00', 'hourly_rental_enabled' => true, 'hourly_price' => '15.05',
            'max_hourly_duration' => 3, 'daily_pricing_type' => '24h', 'discounts_enabled' => true,
        ]);
        $vehicle->setRelation('discounts', collect([
            new NomasAtlaide(['minimum_hours' => 2, 'unit' => 'hour', 'percent' => 10]),
            new NomasAtlaide(['minimum_hours' => 24, 'unit' => 'day', 'percent' => 5]),
            new NomasAtlaide(['minimum_hours' => 72, 'unit' => 'day', 'percent' => 15]),
        ]));
        $from = CarbonImmutable::parse('2026-12-16 10:00', RentalPricing::ZONE);
        $quote = (new RentalPricing)->quote($vehicle, $from, $from->addSeconds($seconds));
        $this->assertSame([$unit, $units, $subtotal, $percent, $amount, $total],
            [$quote['unit'], $quote['units'], $quote['subtotal'], $quote['discount_percent'], $quote['discount_amount'], $quote['total']]);
        $this->assertSame($percent ?: null, $quote['applied_discount']['percent'] ?? null);
    }

    public function test_fixed_return_discount_across_riga_clock_changes(): void
    {
        $vehicle = new Transportlidzeklis([
            'dienas_nomas_cena' => '50.00', 'daily_pricing_type' => 'fixed', 'daily_return_time' => '09:00',
            'discounts_enabled' => true,
        ]);
        $vehicle->setRelation('discounts', collect([new NomasAtlaide(['minimum_hours' => 24, 'unit' => 'day', 'percent' => 20])]));
        foreach (['2026-03-28' => [23, '50.00'], '2026-10-24' => [25, '40.00']] as $date => [$hours, $total]) {
            $from = CarbonImmutable::parse($date.' 09:00', RentalPricing::ZONE);
            $quote = (new RentalPricing)->quote($vehicle, $from, $from->addDay());
            $this->assertSame(1, $quote['units']);
            $this->assertSame($hours * 3600, $quote['duration_seconds']);
            $this->assertSame($total, $quote['total']);
        }
    }

    public static function periods(): array
    {
        $start = '2026-12-16 10:00';

        return [
            ['24h', false, $start, '2026-12-16 10:01', 'day', 1],
            ['24h', true, $start, '2026-12-16 10:01', 'hour', 1],
            ['24h', true, $start, '2026-12-16 11:00', 'hour', 1],
            ['24h', true, $start, '2026-12-16 11:01', 'hour', 2],
            ['24h', true, $start, '2026-12-16 13:00', 'hour', 3],
            ['24h', true, $start, '2026-12-16 13:01', 'day', 1],
            ['24h', true, $start, '2026-12-17 10:00', 'day', 1],
            ['24h', true, $start, '2026-12-17 10:01', 'day', 2],
            ['24h', true, $start, '2026-12-18 10:00', 'day', 2],
            ['24h', true, $start, '2026-12-18 10:01', 'day', 3],
            ['fixed', true, '2026-12-31 23:30', '2027-01-01 01:00', 'hour', 2],
            ['fixed', true, $start, '2026-12-16 20:00', 'day', 1],
            ['fixed', true, $start, '2026-12-17 08:00', 'day', 1],
            ['fixed', true, $start, '2026-12-17 09:00', 'day', 1],
            ['fixed', true, $start, '2026-12-17 09:01', 'day', 2],
            ['fixed', true, $start, '2026-12-18 09:00', 'day', 2],
            ['fixed', true, $start, '2026-12-18 09:01', 'day', 3],
            ['fixed', false, '2026-12-31 01:00', '2027-01-01 09:00', 'day', 1],
            ['24h', false, '2026-03-28 09:00', '2026-03-29 10:00', 'day', 1],
            ['fixed', false, '2026-03-28 09:00', '2026-03-29 10:00', 'day', 2],
            ['24h', false, '2026-10-24 09:00', '2026-10-25 09:00', 'day', 2],
            ['fixed', false, '2026-10-24 09:00', '2026-10-25 09:00', 'day', 1],
            ['fixed', true, '2026-10-25 02:30', '2026-10-25 04:30', 'hour', 3],
            ['fixed', true, '2026-03-29 02:30', '2026-03-29 04:30', 'hour', 1],
        ];
    }

    public function test_missing_and_repeated_riga_cutoffs_have_deterministic_instants(): void
    {
        $vehicle = new Transportlidzeklis([
            'dienas_nomas_cena' => '30.00', 'daily_pricing_type' => 'fixed', 'daily_return_time' => '03:30',
        ]);
        foreach (['2026-03-29' => '04:30:00+03:00', '2026-10-25' => '03:30:00+02:00'] as $date => $time) {
            $end = CarbonImmutable::parse($date.'T'.$time)->utc();
            $start = $end->subDay();
            $quote = (new RentalPricing)->quote($vehicle, $start, $end);
            $this->assertSame(1, $quote['units']);
            $this->assertSame($end->toIso8601String(), $quote['paid_until']);
            $this->assertSame(2, (new RentalPricing)->quote($vehicle, $start, $end->addMinute())['units']);
        }
    }

    #[DataProvider('periods')]
    public function test_period(string $mode, bool $enabled, string $start, string $end, string $unit, int $count): void
    {
        $vehicle = new Transportlidzeklis([
            'dienas_nomas_cena' => '50.00', 'hourly_rental_enabled' => $enabled,
            'hourly_price' => '15.01', 'max_hourly_duration' => 3,
            'daily_pricing_type' => $mode, 'daily_return_time' => '09:00',
        ]);
        $from = CarbonImmutable::parse($start, RentalPricing::ZONE);
        $to = CarbonImmutable::parse($end, RentalPricing::ZONE);
        $quote = (new RentalPricing)->quote($vehicle, $from, $to);
        $this->assertSame($unit, $quote['unit']);
        $this->assertSame($quote['total'], $quote['subtotal']);
        $this->assertNull($quote['applied_discount']);
        $this->assertSame($count, $quote['units']);
        $this->assertSame($unit === 'hour' ? (15 * $count).'.0'.$count : (50 * $count).'.00', $quote['total']);
        $until = $unit === 'day' && $mode === 'fixed' ? $from->addDays($count)->setTime(9, 0)->utc()
            : $from->utc()->addHours($count * ($unit === 'day' ? 24 : 1));
        $this->assertSame($until->toIso8601String(), $quote['paid_until']);
    }
}
