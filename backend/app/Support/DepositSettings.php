<?php

namespace App\Support;

use Illuminate\Http\Request;

final class DepositSettings
{
    public static function validated(Request $request): array
    {
        if (! $request->exists('deposit')) {
            return [];
        }

        $input = $request->validate([
            'deposit' => ['required', 'array:enabled,amount,terms'],
            'deposit.enabled' => ['required', 'boolean'],
            'deposit.amount' => ['required_if:deposit.enabled,true,1', 'prohibited_unless:deposit.enabled,true,1',
                'nullable', 'numeric', 'gt:0', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/D'],
            'deposit.terms' => ['prohibited_unless:deposit.enabled,true,1', 'nullable', 'string', 'max:2000'],
        ], [
            'deposit.amount.*' => __('deposit.amount'),
            'deposit.terms.*' => __('deposit.terms'),
            'deposit.enabled.*' => __('deposit.invalid'),
            'deposit.*' => __('deposit.invalid'),
        ])['deposit'];

        return [
            'deposit_cents' => $input['enabled'] ? RentalPricing::cents((string) $input['amount']) : 0,
            'deposit_terms' => $input['enabled'] ? ($input['terms'] ?? null) : null,
        ];
    }
}
