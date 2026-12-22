<?php

namespace App\Handover;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class Inspection
{
    /** Use the contract snapshot even if the listing is changed after booking. */
    public static function schema(array $vehicle): array
    {
        $type = mb_strtolower(trim($vehicle['veids'] ?? ''));
        $drive = mb_strtolower(trim($vehicle['degvielas_veids'] ?? ''));
        $car = in_array($type, ['auto', 'automašīna', 'vieglā automašīna', 'suv', 'kravas auto', 'furgons', 'mikroautobuss'], true);
        $motorcycle = in_array($type, ['motocikls', 'kvadracikls', 'mopēds'], true);
        $cycle = in_array($type, ['velosipēds', 'elektrovelosipēds', 'skrejritenis', 'elektroskrejritenis', 'elektriskais skrejritenis'], true);
        $water = in_array($type, ['laiva', 'ūdens motocikls'], true);
        $trailer = $type === 'piekabe';
        $hybrid = str_contains($drive, 'hibr');
        $electric = ! $trailer && ($hybrid || str_contains($drive, 'elektr') || str_contains($type, 'elektr'));
        $fuel = ! $cycle && ! $trailer && ($hybrid || in_array($drive, ['benzīns', 'dīzelis', 'gāze'], true));

        $readings = [];
        if ($car || $motorcycle) {
            $readings[] = 'km';
        }
        if ($fuel) {
            $readings[] = 'fuel';
        }
        if ($electric) {
            $readings[] = 'charge';
        }
        $conditions = [$cycle ? 'frame' : ($water ? 'hull' : 'body')];
        $categories = ['front', 'rear', 'left', 'right'];
        if ($car) {
            $conditions[] = 'interior';
            $categories[] = 'interior';
        }
        if (! $water) {
            $conditions[] = 'wheels';
        }
        if ($cycle) {
            $categories[] = 'brakes';
        }
        if ($water) {
            $categories[] = 'hull';
        }
        if ($readings) {
            $categories[] = 'dashboard';
        }
        array_push($categories, 'damage', 'other');
        array_push($conditions, 'cleanliness', 'damage', 'faults');

        $equipment = match (true) {
            $car => ['keys', 'documents', 'firstAid', 'extinguisher', 'triangle'],
            $motorcycle => ['keys', 'documents', 'helmet', 'firstAid'],
            $cycle => ['helmet', 'lock'],
            $water => ['documents', 'vest', 'firstAid'],
            $trailer => ['documents'],
            default => [],
        };
        if ($electric) {
            $equipment[] = 'cable';
        }

        return compact('readings', 'conditions', 'categories', 'equipment');
    }

    /** Drafts may be partial, but can never contain another role's fields. */
    public static function validate(array $values, array $schema, bool $owner, bool $complete, array $additional = []): array
    {
        $presence = $complete ? 'required' : 'nullable';
        $rules = $additional + ['notes' => 'nullable|string|max:2000'];
        if ($owner) {
            $rules['location'] = "$presence|string|max:250";
            foreach ($schema['conditions'] as $name) {
                $rules[$name] = "$presence|string|max:1000";
            }
            foreach ($schema['readings'] as $name) {
                $max = $name === 'km' ? 9999999 : 100;
                $rules[$name] = "nullable|integer|min:0|max:$max";
            }
            foreach ($schema['equipment'] as $name) {
                $rules[$name] = $name === 'keys' ? "$presence|integer|min:0|max:100" : [$presence, 'string', Rule::in(['yes', 'no'])];
            }
            $rules['extras'] = 'sometimes|array|list|max:20';
            $rules['extras.*'] = 'required|string|max:120|distinct:ignore_case';
        } else {
            $rules['damage'] = 'nullable|string|max:1000';
        }
        abort_if(array_diff_key($values, $rules), 422);
        $data = Validator::make($values, $rules)->validate();
        foreach (array_merge($schema['readings'], ['keys']) as $field) {
            if (isset($data[$field])) {
                abort_if(is_bool($data[$field]), 422);
                $data[$field] = (int) $data[$field];
            }
        }

        return $data;
    }
}
