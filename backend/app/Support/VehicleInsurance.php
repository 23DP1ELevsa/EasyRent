<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class VehicleInsurance
{
    private const UNKNOWN = ['octa' => 'unknown', 'kasko' => 'unknown'];

    // Omission preserves existing terms. A provider can explicitly clear them with null.
    public static function validated(Request $request): array
    {
        if (! $request->exists('insurance')) {
            return [];
        }

        $status = ['sometimes', 'required', 'string', 'in:yes,no,unknown,na'];
        $text = ['nullable', 'string', 'max:2000'];
        $data = $request->validate([
            'insurance' => ['nullable', 'array:octa,kasko,deductible,insurer,valid_until,coverage,exclusions,conditions,confirmed'],
            'insurance.octa' => $status,
            'insurance.kasko' => $status,
            'insurance.deductible' => ['nullable', 'numeric', 'regex:/^\d{1,8}(?:\.\d{1,2})?$/D'],
            'insurance.insurer' => ['nullable', 'string', 'max:150'],
            'insurance.valid_until' => ['nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:'.now(RentalPricing::ZONE)->toDateString()],
            'insurance.coverage' => $text,
            'insurance.exclusions' => $text,
            'insurance.conditions' => $text,
            'insurance.confirmed' => ['required_with:insurance', 'boolean'],
        ], [
            'insurance.octa.*' => __('insurance.invalid'),
            'insurance.kasko.*' => __('insurance.invalid'),
            'insurance.deductible.*' => __('insurance.deductible'),
            'insurance.valid_until.*' => __('insurance.date'),
            'insurance.confirmed.*' => __('insurance.confirm'),
            'insurance.insurer.*' => __('insurance.insurer'),
            'insurance.coverage.*' => __('insurance.text'),
            'insurance.exclusions.*' => __('insurance.text'),
            'insurance.conditions.*' => __('insurance.text'),
            'insurance.*' => __('insurance.invalid'),
        ])['insurance'];

        if ($data === null) {
            return ['insurance' => null];
        }
        if (! $request->boolean('insurance.confirmed')) {
            throw ValidationException::withMessages(['insurance.confirmed' => __('insurance.confirm')]);
        }

        unset($data['confirmed']);
        $terms = array_filter($data, fn ($value) => $value !== null) + self::UNKNOWN;
        if ($terms == self::UNKNOWN) {
            return ['insurance' => null];
        }
        if (isset($terms['deductible'])) {
            $terms['deductible'] = RentalPricing::euros(RentalPricing::cents((string) $terms['deductible']));
        }
        $terms['confirmed_at'] = now()->toISOString();

        return ['insurance' => $terms];
    }

    public static function snapshot(?array $terms, CarbonInterface $end): array
    {
        $until = $terms['valid_until'] ?? null;
        // Rental intervals are half-open. A return at midnight uses the previous insured day.
        $validity = match (true) {
            ! $until => 'unknown',
            $until < now(RentalPricing::ZONE)->toDateString() => 'expired',
            $until < $end->toImmutable()->setTimezone(RentalPricing::ZONE)->subSecond()->toDateString() => 'ends_early',
            default => 'within_period',
        };

        return ($terms ?? self::UNKNOWN) + ['validity' => $validity];
    }
}
