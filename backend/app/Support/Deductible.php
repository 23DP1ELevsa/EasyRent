<?php

namespace App\Support;

use Illuminate\Http\Request;

final class Deductible
{
    public static function validated(Request $request): array
    {
        $input = $request->validate([
            'deductible' => ['sometimes', 'nullable', 'numeric', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/D'],
        ], ['deductible.*' => __('deposit.deductible_invalid')]);

        if (! array_key_exists('deductible', $input)) {
            return [];
        }

        return ['deductible_cents' => $input['deductible'] === null
            ? null : RentalPricing::cents((string) $input['deductible'])];
    }

    public static function terms(?int $cents): ?array
    {
        if ($cents === null) {
            return null;
        }

        $terms = [];
        foreach (['lv', 'ru', 'en'] as $locale) {
            $terms[$locale] = __('deposit.deductible_terms', ['amount' => RentalPricing::euros($cents)], $locale);
        }

        return $terms;
    }
}
