<?php

namespace App\Contracts;

use App\Models\NomasLigums;
use App\Support\DrivingLicence;
use App\Support\RentalPricing;
use Carbon\CarbonImmutable;

final class TemplateV1
{
    public const VERSION = '1.0';

    public static function build(NomasLigums $record, array $facts, string $locale): array
    {
        $copy = require resource_path("contracts/v1/$locale.php");
        $time = fn (string $iso) => CarbonImmutable::parse($iso)->setTimezone(RentalPricing::ZONE)->format('d/m/y H:i (P)');
        $eur = fn ($amount) => RentalPricing::euros(RentalPricing::cents((string) $amount)).' EUR';
        $price = $facts['pricing'];
        $vehicle = $facts['vehicle'];
        $owner = $facts['owner'];
        $client = $facts['client'];
        $fields = fn (array $items) => array_values(array_filter($items, fn ($item) => filled($item[1]) && $item[1] !== '-'));
        $sections = [];
        foreach ($copy['sections'] as $number => $text) {
            $heading = array_shift($text);
            $sections[$number] = ['title' => "$number. $heading", 'paragraphs' => $text];
        }

        $sections[1]['parties'] = [
            [$copy['owner'], $owner['name'] ?: $copy['missing'], $fields([
                [$copy['registration'], $owner['registration']],
                [$copy['email'], $owner['email']], [$copy['phone'], $owner['phone']],
            ])],
            [$copy['client'], $client['name'] ?: $copy['missing'], $fields([
                [$copy['email'], $client['email']], [$copy['phone'], $client['phone']],
            ])],
        ];
        $licence = $vehicle[DrivingLicence::FIELD] ?? null;
        $sections[2]['fields'] = $fields([
            [$copy['vehicle'], trim($vehicle['marka'].' '.$vehicle['modelis'])],
            [$copy['type'], $vehicle['veids']], [$copy['plate'], $vehicle['registracijas_numurs']],
            [$copy['licence'], in_array($licence, ['NONE', 'OTHER'], true) ? null : $licence],
        ]);
        $sections[3]['fields'] = [
            [$copy['start'], $time($facts['start'])], [$copy['end'], $time($facts['end'])],
            [$copy['place'], $facts['location'] ?: $copy['missing']],
        ];
        $discount = $price['applied_discount'];
        $detail = $discount ? ' · '.$discount['minimum'].' '.$copy[$discount['unit']].'+' : '';
        $sections[4]['rows'] = [
            [$copy['subtotal'].' · '.$price['units'].' '.$copy[$price['unit']].' × '.$eur($price['unit_price']), $eur($price['subtotal'])],
            [$copy['discount'].' ('.$price['discount_percent'].'%'.$detail.')', ($discount ? '−' : '').$eur($price['discount_amount'])],
            [$copy['rent'], $eur($price['rental_total'])],
            [$copy['deposit'], RentalPricing::euros($price['deposit_cents']).' EUR'],
            [$copy['total'], $eur($price['total'])],
        ];
        $sections[4]['paragraphs'][] = $copy['expires'].' '.$time($facts['expires']).'.';
        if ($terms = $price['no_show'] ?? null) {
            $sections[4]['paragraphs'][] = __('claims.terms', [
                'minutes' => $terms['minutes'], 'percent' => $terms['percent'],
                'amount' => RentalPricing::euros($terms['fee_cents']),
            ], $locale);
        }
        if (isset($price['deductible_terms'][$locale])) {
            $sections[12]['paragraphs'][] = $price['deductible_terms'][$locale];
        }
        if (! $price['deposit_cents']) {
            $sections[5]['paragraphs'] = [$copy['none']];
        } elseif (filled($price['deposit_terms'])) {
            $sections[5]['note'] = [$copy['terms'], $price['deposit_terms']];
        }
        foreach (['fuel' => 10, 'charge' => 10, 'late' => 11] as $key => $number) {
            $rate = $price['settings']['papildu_tarifi'][$key] ?? null;
            if ($rate !== null) {
                $sections[$number]['fields'][] = [$copy[$key], $eur($rate)];
            }
        }
        $sections[20]['signatures'] = [$copy['owner'], $copy['client']];

        return [
            'locale' => $locale, 'title' => $copy['title'], 'number' => $record->numurs,
            'reference' => $copy['booking'].' #'.$record->getKey().'   ·   '.$record->datums.'   ·   Europe/Riga   ·   v'.$record->versija,
            'status' => $copy['status'], 'warning' => $copy['warning'],
            'sections' => array_values($sections),
        ];
    }
}
