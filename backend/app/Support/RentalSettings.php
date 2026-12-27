<?php

namespace App\Support;

use App\Models\NomasAtlaide;
use App\Models\Transportlidzeklis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class RentalSettings
{
    /** Called inside the provider's listing transaction, with ownership already verified. */
    public static function saveDiscounts(Request $request, Transportlidzeklis $vehicle): void
    {
        if (! $request->exists('discounts')) {
            return;
        }

        // Bound the list before inspecting nested values, including multipart form strings.
        $rules = $request->input('discounts');
        if (! is_array($rules) || ! array_is_list($rules) || count($rules) > NomasAtlaide::LIMIT) {
            throw ValidationException::withMessages(['discounts' => __('rental.discount_limit', ['max' => NomasAtlaide::LIMIT])]);
        }
        $rows = [];
        foreach ($rules as $index => $rule) {
            if (! is_array($rule) || count($rule) !== 3 || ! in_array($rule['unit'] ?? null, ['hour', 'day'], true)
                || ! self::positiveInteger($rule['minimum'] ?? null, 999999)
                || ! self::positiveInteger($rule['percent'] ?? null, 99)) {
                throw ValidationException::withMessages(["discounts.$index" => __('rental.discount_invalid')]);
            }
            $hours = (int) $rule['minimum'] * ($rule['unit'] === 'day' ? 24 : 1);
            if (isset($rows[$hours])) {
                throw ValidationException::withMessages(["discounts.$index" => __('rental.discount_duplicate')]);
            }
            $rows[$hours] = ['minimum_hours' => $hours, 'unit' => $rule['unit'], 'percent' => (int) $rule['percent']];
        }

        $vehicle->discounts()->whereNotIn('minimum_hours', array_keys($rows))->delete();
        if ($rows) {
            $vehicle->discounts()->upsert(array_values($rows), ['transportlidzeklis_id', 'minimum_hours'], ['unit', 'percent']);
        }
    }

    private static function positiveInteger(mixed $value, int $max): bool
    {
        return (is_int($value) || is_string($value)) && preg_match('/^[1-9][0-9]{0,5}$/D', (string) $value)
            && (int) $value <= $max;
    }

    public static function validated(Request $request, ?Transportlidzeklis $vehicle = null, bool $draft = false, bool $publishing = false): array
    {
        $fields = [...RentalPricing::FIELDS, 'blocked_dates', 'discounts_enabled'];
        if ($vehicle && ! $publishing && ! $request->hasAny($fields)) {
            return [];
        }
        $input = $request->only($fields) + ($vehicle?->only($fields) ?? []) + [
            'daily_pricing_type' => '24h', 'hourly_rental_enabled' => false,
            'discounts_enabled' => false,
        ];
        if ($vehicle && ! $request->exists('daily_return_time')) {
            $input['daily_return_time'] = substr((string) $vehicle->daily_return_time, 0, 5);
        }

        $required = $draft ? 'nullable' : 'required';
        $money = [$required, 'regex:/^\d{1,8}(?:\.\d{1,2})?$/D', 'numeric', 'gt:0'];
        $data = Validator::make($input, [
            'dienas_nomas_cena' => $money,
            'hourly_rental_enabled' => ['required', 'boolean'],
            'discounts_enabled' => ['required', 'boolean'],
            'hourly_price' => ['exclude_unless:hourly_rental_enabled,true,1', ...$money],
            'max_hourly_duration' => ['exclude_unless:hourly_rental_enabled,true,1', $required, 'integer', 'between:1,23'],
            'daily_pricing_type' => ['required', 'in:24h,fixed'],
            'daily_return_time' => ['exclude_unless:daily_pricing_type,fixed', $required, 'date_format:H:i'],
            'blocked_dates' => ['nullable', 'array', 'list', 'max:366'],
            'blocked_dates.*' => ['required', 'distinct', 'date_format:Y-m-d'],
        ], [
            'dienas_nomas_cena.*' => __('rental.price'),
            'hourly_price.*' => __('rental.price'),
            'max_hourly_duration.*' => __('rental.hours'),
            'daily_return_time.*' => __('rental.time'),
            'daily_pricing_type.*' => __('rental.invalid'),
            'hourly_rental_enabled.*' => __('rental.invalid'),
            'discounts_enabled.*' => __('rental.invalid'),
            'blocked_dates.*' => __('rental.blocks'),
            'blocked_dates.*.*' => __('rental.blocks'),
        ])->validate();
        $data += ['hourly_price' => null, 'max_hourly_duration' => null, 'daily_return_time' => null];

        if (! $draft && $data['hourly_rental_enabled'] && RentalPricing::cents($data['hourly_price']) * $data['max_hourly_duration']
            > RentalPricing::cents($data['dienas_nomas_cena'])) {
            throw ValidationException::withMessages(['hourly_price' => __('rental.limit')]);
        }
        if ($vehicle) {
            $added = array_diff($data['blocked_dates'] ?? [], $vehicle->blocked_dates ?? []);
            RentalAvailability::checkBlocks($vehicle, $added);
        }

        return $data;
    }
}
