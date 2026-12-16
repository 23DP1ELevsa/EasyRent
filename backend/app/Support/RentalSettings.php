<?php

namespace App\Support;

use App\Models\Transportlidzeklis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class RentalSettings
{
    public static function validated(Request $request, ?Transportlidzeklis $vehicle = null): array
    {
        $fields = [...RentalPricing::FIELDS, 'blocked_dates'];
        if ($vehicle && ! $request->hasAny($fields)) {
            return [];
        }
        $input = $request->only($fields) + ($vehicle?->only($fields) ?? []) + [
            'daily_pricing_type' => '24h', 'hourly_rental_enabled' => false,
        ];
        if ($vehicle && ! $request->exists('daily_return_time')) {
            $input['daily_return_time'] = substr((string) $vehicle->daily_return_time, 0, 5);
        }

        $money = ['required', 'regex:/^\d{1,8}(?:\.\d{1,2})?$/D', 'numeric', 'gt:0'];
        $data = Validator::make($input, [
            'dienas_nomas_cena' => $money,
            'hourly_rental_enabled' => ['required', 'boolean'],
            'hourly_price' => ['exclude_unless:hourly_rental_enabled,true,1', ...$money],
            'max_hourly_duration' => ['exclude_unless:hourly_rental_enabled,true,1', 'required', 'integer', 'between:1,23'],
            'daily_pricing_type' => ['required', 'in:24h,fixed'],
            'daily_return_time' => ['exclude_unless:daily_pricing_type,fixed', 'required', 'date_format:H:i'],
            'blocked_dates' => ['nullable', 'array', 'list', 'max:366'],
            'blocked_dates.*' => ['required', 'distinct', 'date_format:Y-m-d'],
        ], [
            'dienas_nomas_cena.*' => __('rental.price'),
            'hourly_price.*' => __('rental.price'),
            'max_hourly_duration.*' => __('rental.hours'),
            'daily_return_time.*' => __('rental.time'),
            'daily_pricing_type.*' => __('rental.invalid'),
            'hourly_rental_enabled.*' => __('rental.invalid'),
            'blocked_dates.*' => __('rental.blocks'),
            'blocked_dates.*.*' => __('rental.blocks'),
        ])->validate();
        $data += ['hourly_price' => null, 'max_hourly_duration' => null, 'daily_return_time' => null];

        if ($data['hourly_rental_enabled'] && RentalPricing::cents($data['hourly_price']) * $data['max_hourly_duration']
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
