<?php

namespace App\Support;

use App\Models\Rezervacija;
use App\Models\Transportlidzeklis;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class VehicleCatalog
{
    private const PUBLIC_PROVIDER = [
        'sniedzejs_id', 'persona_id', 'iela', 'majas_numurs', 'dzivokla_numurs',
        'pilseta', 'pasta_indekss', 'latitude', 'longitude',
    ];

    private const PUBLIC_CONTACT = ['persona_id', 'vards', 'uzvards', 'kontakttalrunis'];

    public static function query(bool $map, CarbonImmutable $now, bool $includePeriods = true, ?Builder $query = null): Builder
    {
        $query ??= Transportlidzeklis::listed();
        if ($map) {
            $query->select([
                'transportlidzeklis_id', 'sniedzejs_id', 'veids_id', 'marka', 'modelis', 'atrumkarba', 'degvielas_veids',
                'dienas_nomas_cena', 'statuss', 'registracijas_numurs', 'vaditaja_apliecibas_kategorija',
                'hourly_rental_enabled', 'hourly_price', 'max_hourly_duration', 'daily_pricing_type', 'daily_return_time',
                'discounts_enabled', 'deposit_cents', 'deposit_terms', 'deductible_cents', 'papildu_tarifi', 'blocked_dates', 'published_at',
            ])->with([
                'discounts:transportlidzeklis_id,minimum_hours,unit,percent',
                'veids:veids_id,nosaukums,tips',
            ]);
        } else {
            $query->with(['discounts', 'veids']);
        }

        return RentalAvailability::withCurrentOccupancy($query->withPhotoSummary(), $now)
            ->with(self::providerRelations())
            ->when($includePeriods, fn ($query) => $query->with(['rezervacijas' => self::upcomingPeriods()]))
            ->withAvg(['atsauksmes as videjais_vertejums' => fn ($query) => $query->visible()], 'vertejums')
            ->withCount(['atsauksmes as atsauksmju_skaits' => fn ($query) => $query->visible()]);
    }

    public static function applyFilters(Builder $query, array $filters): void
    {
        foreach (['veids_id', 'sniedzejs_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['statuss'])) {
            $filters['statuss'] === Transportlidzeklis::PUBLISHED
                ? $query->published() : $query->where('statuss', Transportlidzeklis::UNPUBLISHED);
        }
        if (isset($filters['min_cena'])) {
            $query->where('dienas_nomas_cena', '>=', $filters['min_cena']);
        }
        if (isset($filters['max_cena'])) {
            $query->where('dienas_nomas_cena', '<=', $filters['max_cena']);
        }
        if (!empty($filters['licence_categories'])) {
            $query->whereIn(DrivingLicence::FIELD, $filters['licence_categories']);
        }
    }

    public static function applyPeriod(Builder $query, ?array $period, CarbonImmutable $now): void
    {
        if ($period && $period[0] < RentalAvailability::earliestPickup($now)) {
            $query->limit(0);
        } elseif ($period) {
            RentalAvailability::withoutConflicts($query, ...$period);
        }
    }

    public static function expose(Transportlidzeklis $transport, ?int $viewer, CarbonImmutable $now, bool $includeLocation = true): void
    {
        RentalAvailability::exposeCurrent($transport, $now);
        // The catalogue needs time windows only, without reservation IDs or payment state.
        ($transport->getRelations()['rezervacijas'] ?? null)?->each(function (Rezervacija $period) {
            if ($period->faktiskais_sakums) {
                $period->sakuma_laiks = $period->faktiskais_sakums->min($period->sakuma_laiks);
                $period->beigu_laiks = $period->occupiedUntil();
            }
            $period->setVisible(['sakuma_laiks', 'beigu_laiks']);
        });
        $photo = $transport->primaryPhoto;
        $transport->setAttribute('primary_photo_url', $transport->isPublished() ? $photo?->publicUrl() : null);
        $transport->unsetRelation('primaryPhoto');

        $provider = $transport->sniedzejs;
        if ($viewer === null || $viewer !== $provider?->persona_id) {
            $transport->makeHidden('registracijas_numurs');
            if (! $transport->discounts_enabled) {
                $transport->unsetRelation('discounts');
            }
        }
        if (! $includeLocation) {
            return;
        }

        if (!$provider) {
            $transport->makeHidden('adrese');

            return;
        }
        $location = $provider->publicPickupLocation();

        $transport->setAttribute('pickup_location', $location);
        $transport->setAttribute('adrese', implode(', ', array_filter([$location['address'], $location['city']])));
        $provider->setAttribute('iela', $provider->publicStreet());
        $provider->makeHidden('dzivokla_numurs');
    }

    public static function providerRelations(): array
    {
        return [
            'sniedzejs:'.implode(',', self::PUBLIC_PROVIDER),
            'sniedzejs.persona:'.implode(',', self::PUBLIC_CONTACT),
        ];
    }

    public static function upcomingPeriods(): \Closure
    {
        return fn ($query) => $query->blocking()->occupiedAfter(now())
            ->select('transportlidzeklis_id', 'sakuma_laiks', 'beigu_laiks', 'faktiskais_sakums', 'returned_at');
    }
}
