<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class RentalAssistantCriteria
{
    public const QUESTIONS = ['city', 'period', 'budget', 'licence', 'type', 'unsupported', 'scope'];

    public const LANGUAGES = ['lv', 'ru', 'en'];

    public const GEARBOXES = ['Automāts', 'Mehānika'];

    public const FUELS = ['Benzīns', 'Dīzelis', 'Elektro'];

    public const BUDGETS = ['per_day', 'per_hour', 'rental_total', 'total_with_deposit'];

    public const SORTS = ['price', 'rating', 'discount', 'deposit'];

    public const FIELDS = [
        'city', 'type_id', 'licences', 'start', 'end', 'budget_cents', 'budget_basis', 'gearbox', 'fuel',
        'vehicle_name', 'min_rating', 'min_discount', 'max_deposit_cents', 'sort',
    ];

    public static function schema(array $typeIds): array
    {
        $nullable = static fn (string $type): array => ['type' => [$type, 'null']];
        $enum = static fn (array $values): array => ['enum' => [...$values, null], 'type' => [is_int($values[0] ?? 0) ? 'integer' : 'string', 'null']];
        $fields = [
            'city' => $nullable('string'),
            'type_id' => $enum($typeIds),
            'licences' => $nullable('array') + ['items' => ['type' => 'string', 'enum' => DrivingLicence::CATEGORIES]],
            'start' => $nullable('string'),
            'end' => $nullable('string'),
            'budget_cents' => $nullable('integer'),
            'budget_basis' => $enum(self::BUDGETS),
            'gearbox' => $enum(self::GEARBOXES),
            'fuel' => $enum(self::FUELS),
            'vehicle_name' => $nullable('string'),
            'min_rating' => $nullable('number'),
            'min_discount' => $nullable('integer'),
            'max_deposit_cents' => $nullable('integer'),
            'sort' => $enum(self::SORTS),
        ];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['language', 'question', 'remove', 'filters'],
            'properties' => [
                'language' => ['type' => 'string', 'enum' => self::LANGUAGES],
                'question' => $enum(self::QUESTIONS),
                'remove' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => self::FIELDS]],
                'filters' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => self::FIELDS,
                    'properties' => $fields,
                ],
            ],
        ];
    }

    public static function parse(array $output, array $typeIds): ?array
    {
        $validator = Validator::make(['result' => $output], [
            'result' => ['required', 'array:language,question,remove,filters'],
            'result.language' => ['required', Rule::in(self::LANGUAGES)],
            'result.question' => ['present', 'nullable', Rule::in(self::QUESTIONS)],
            'result.remove' => ['present', 'array', 'list', 'max:'.count(self::FIELDS)],
            'result.remove.*' => ['required', 'string', 'distinct', Rule::in(self::FIELDS)],
            'result.filters' => ['required', 'array:'.implode(',', self::FIELDS)],
            'result.filters.city' => ['present', 'nullable', 'string', 'max:70', 'regex:/^[\pL\pM][\pL\pM .\x{2019}\x27-]*$/uD'],
            'result.filters.type_id' => ['present', 'nullable', 'integer', Rule::in($typeIds)],
            'result.filters.licences' => ['present', 'nullable', 'array', 'list', 'min:1', 'max:'.count(DrivingLicence::CATEGORIES)],
            'result.filters.licences.*' => ['required', 'string', 'distinct', Rule::in(DrivingLicence::CATEGORIES)],
            'result.filters.start' => ['present', 'nullable', 'string', 'date_format:Y-m-d\TH:i,Y-m-d,H:i'],
            'result.filters.end' => ['present', 'nullable', 'string', 'date_format:Y-m-d\TH:i,Y-m-d,H:i'],
            'result.filters.budget_cents' => ['present', 'nullable', 'integer', 'between:0,9999999999'],
            'result.filters.budget_basis' => ['present', 'nullable', Rule::in(self::BUDGETS)],
            'result.filters.gearbox' => ['present', 'nullable', Rule::in(self::GEARBOXES)],
            'result.filters.fuel' => ['present', 'nullable', Rule::in(self::FUELS)],
            'result.filters.vehicle_name' => ['present', 'nullable', 'string', 'max:70', 'regex:/^[\pL\pM\d][\pL\pM\d .+\/-]*$/uD'],
            'result.filters.min_rating' => ['present', 'nullable', 'numeric', 'between:1,5'],
            'result.filters.min_discount' => ['present', 'nullable', 'integer', 'between:1,100'],
            'result.filters.max_deposit_cents' => ['present', 'nullable', 'integer', 'between:0,99999999'],
            'result.filters.sort' => ['present', 'nullable', Rule::in(self::SORTS)],
        ]);

        if ($validator->fails()) {
            return null;
        }

        $filters = array_filter($output['filters'], fn ($value) => $value !== null);
        foreach (['type_id', 'budget_cents', 'min_discount', 'max_deposit_cents'] as $field) {
            if (isset($filters[$field])) {
                $filters[$field] = (int) $filters[$field];
            }
        }
        if (isset($filters['min_rating'])) {
            $filters['min_rating'] = (float) $filters['min_rating'];
        }

        return array_replace($output, ['filters' => $filters]);
    }

    public static function period(array $filters): ?array
    {
        if (! isset($filters['start'], $filters['end'])) {
            return null;
        }

        $period = [];
        foreach (['start', 'end'] as $field) {
            $text = $filters[$field];
            if (! str_contains($text, 'T')) {
                return null;
            }
            $local = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $text, RentalPricing::ZONE);
            if (! $local || $local->format('Y-m-d\TH:i') !== $text) {
                return null;
            }
            $instant = $local->utc();
            if ($instant < RentalAvailability::earliestPickup() || $instant->getTimestampMs() > RentalAvailability::LAST_MINUTE
                || $instant->subHour()->setTimezone(RentalPricing::ZONE)->format('Y-m-d\TH:i') === $text
                || $instant->addHour()->setTimezone(RentalPricing::ZONE)->format('Y-m-d\TH:i') === $text) {
                return null;
            }
            $period[] = $instant;
        }

        return $period[0] < $period[1] ? $period : null;
    }

    public static function cityKey(string $city): string
    {
        $key = Str::lower(Str::transliterate(Str::squish($city)));

        return match ($key) {
            'rigu', 'rige' => 'riga',
            'yurmala', 'iurmala' => 'jurmala',
            'liepaia', 'liyepaya', 'liepaya' => 'liepaja',
            'yalgava', 'ielgava', 'elgava', 'yelgava' => 'jelgava',
            "daugavpils'", 'daugavpilse' => 'daugavpils',
            'rezekne', 'rezekne.' => 'rezekne',
            'tukums', 'tukumse' => 'tukums',
            default => $key,
        };
    }
}
