<?php

namespace App\Handover;

use App\Support\RentalPricing;
use Illuminate\Validation\Rule;

final class ReturnInspection
{
    /** Section numbers always refer to the issued agreement, never the live template. */
    public static function clauses(array $contract): array
    {
        $clauses = [];
        foreach ($contract['documents'] as $locale => $document) {
            foreach ($document['sections'] as $index => $section) {
                if ($index >= 3 && ! isset($section['signatures'])) {
                    $clauses[$index + 1][$locale] = $section['title'];
                }
            }
        }

        return $clauses;
    }

    public static function validate(array $values, array $source, bool $owner, bool $final, array $contract): array
    {
        $rules = $owner ? [
            'wear' => 'nullable|string|max:1000',
            'excessDirt' => 'nullable|string|max:1000',
            'violation' => 'nullable|string|max:1000',
            'claimAmount' => [$final ? 'required_with:claimReason,clause' : 'sometimes', 'nullable', 'string', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/D'],
            'claimReason' => [$final ? 'required_with:claimAmount,clause' : 'sometimes', 'nullable', 'string', 'max:1000'],
            'clause' => [$final ? 'required_with:claimAmount,claimReason' : 'sometimes', 'nullable', 'integer',
                Rule::in(array_keys(self::clauses($contract)))],
        ] : ['objection' => 'sometimes|boolean'];
        $fields = Inspection::validate($values, $source['schema'], $owner, $final, $rules);
        if (! $owner) {
            if (isset($fields['objection'])) {
                $fields['objection'] = (bool) $fields['objection'];
            }

            return $fields;
        }
        if (isset($fields['clause'])) {
            $fields['clause'] = (int) $fields['clause'];
        }
        if (isset($fields['claimAmount'])) {
            $cents = RentalPricing::cents($fields['claimAmount']);
            abort_unless($cents > 0, 422);
            $fields['claimAmount'] = RentalPricing::euros($cents);
        }
        if ($final) {
            $before = $source['inspection']['owner'];
            foreach ($source['schema']['readings'] as $key) {
                abort_if(isset($before[$key]) && ! isset($fields[$key]), 422);
            }
            abort_if(isset($before['km']) && $fields['km'] < $before['km'], 422);
        }

        return $fields;
    }

    public static function comparison(array $source, array $after): array
    {
        $before = $source['inspection']['owner'];
        $delta = [];
        foreach ($source['schema']['readings'] as $key) {
            if (isset($before[$key], $after[$key])) {
                $delta[$key] = $after[$key] - $before[$key];
            }
        }
        $missing = [];
        foreach ($source['schema']['equipment'] as $key) {
            if ($key === 'keys' && $before[$key] > $after[$key]) {
                $missing[$key] = $before[$key] - $after[$key];
            } elseif ($before[$key] === 'yes' && $after[$key] === 'no') {
                $missing[$key] = 1;
            }
        }
        $extras = array_values(array_udiff($before['extras'] ?? [], $after['extras'] ?? [],
            fn ($a, $b) => strcmp(mb_strtolower($a), mb_strtolower($b))));

        return compact('delta', 'missing', 'extras');
    }
}
