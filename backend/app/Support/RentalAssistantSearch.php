<?php

namespace App\Support;

use App\Models\PakalpojumuSniedzejs;
use App\Models\Transportlidzeklis;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class RentalAssistantSearch
{
    public function __construct(private RentalPricing $pricing) {}

    public function search(array $filters, array $period, ?int $viewer): array
    {
        $now = CarbonImmutable::now()->startOfSecond();
        if ($period[0] < RentalAvailability::earliestPickup($now)) {
            return [];
        }
        $query = VehicleCatalog::query(false, $now, includePeriods: false)->published();
        if ($filters['city'] !== 'ANY') {
            $city = RentalAssistantCriteria::cityKey($filters['city']);
            $cities = PakalpojumuSniedzejs::query()->whereNotNull('pilseta')->distinct()->pluck('pilseta')
                ->filter(fn ($name) => RentalAssistantCriteria::cityKey($name) === $city)->values();
            $query->whereHas('sniedzejs', fn ($provider) => $provider->whereIn('pilseta', $cities));
        }
        $basis = $filters['budget_basis'] ?? 'rental_total';
        $budget = $filters['budget_cents'] ?? null;
        VehicleCatalog::applyFilters($query, [
            'veids_id' => $filters['type_id'] ?? null,
            'licence_categories' => $filters['licences'] ?? [],
            'max_cena' => $budget !== null && $basis === 'per_day' ? RentalPricing::euros($budget) : null,
        ]);
        VehicleCatalog::applyPeriod($query, $period, $now);
        foreach (['gearbox' => 'atrumkarba', 'fuel' => 'degvielas_veids', 'max_deposit_cents' => 'deposit_cents'] as $key => $field) {
            if (isset($filters[$key])) {
                $query->where($field, $key === 'max_deposit_cents' ? '<=' : '=', $filters[$key]);
            }
        }
        if ($basis === 'per_hour') {
            $query->where('hourly_rental_enabled', true)->where('hourly_price', '<=', RentalPricing::euros($budget));
        }

        $best = [];
        foreach ($query->lazyById(100) as $vehicle) {
            if (! $this->matches($vehicle, $filters) || RentalAvailability::hasBlockedDates($vehicle, ...$period)) {
                continue;
            }
            try {
                $quote = $this->pricing->quote($vehicle, ...$period);
            } catch (HttpExceptionInterface $error) {
                if ($error->getStatusCode() !== 422) {
                    throw $error;
                }

                continue;
            }

            $price = RentalPricing::cents(match ($basis) {
                'total_with_deposit' => $quote['total'],
                'per_day' => $vehicle->dienas_nomas_cena,
                'per_hour' => $vehicle->hourly_price,
                default => $quote['rental_total'],
            });
            if (($basis === 'per_hour' && $quote['unit'] !== 'hour') || ($budget !== null && $price > $budget)
                || $quote['discount_percent'] < ($filters['min_discount'] ?? 0)) {
                continue;
            }

            $rating = (float) $vehicle->videjais_vertejums;
            $priority = match ($filters['sort'] ?? 'price') {
                'rating' => -$rating,
                'discount' => -$quote['discount_percent'],
                'deposit' => $quote['deposit_cents'],
                default => $price,
            };
            $best[] = [
                'rank' => [$priority, $price, -$rating, $vehicle->getKey()],
                'vehicle' => $vehicle,
                'quote' => array_intersect_key($quote, array_flip(['rental_total', 'total', 'discount_percent', 'deposit_cents'])),
            ];
            usort($best, fn ($a, $b) => $a['rank'] <=> $b['rank']);
            if (count($best) > 4) {
                array_pop($best);
            }
        }

        return array_map(function (array $match) use ($viewer, $now) {
            VehicleCatalog::expose($match['vehicle'], $viewer, $now);

            return ['vehicle' => $match['vehicle'], 'quote' => $match['quote']];
        }, $best);
    }

    private function matches(Transportlidzeklis $vehicle, array $filters): bool
    {
        if (isset($filters['min_rating']) && (float) $vehicle->videjais_vertejums < $filters['min_rating']) {
            return false;
        }
        if (! isset($filters['vehicle_name'])) {
            return true;
        }

        $normalize = static fn (string $text): string => Str::lower(Str::transliterate(Str::squish($text)));

        return str_contains($normalize($vehicle->marka.' '.$vehicle->modelis), $normalize($filters['vehicle_name']));
    }
}
