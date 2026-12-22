<?php

namespace App\Claims;

use App\Contracts\RentalAgreement;
use App\Handover\ReturnInspection;
use App\Models\Rezervacija;
use App\Signing\ReturnDocument;
use App\Signing\Signing;

final class ClaimDocuments
{
    public static function inspection(Rezervacija $booking): array
    {
        abort_unless($booking->returned_at && $booking->return_signed_at, 409, __('deposit.conflict'));
        $doc = ReturnDocument::load($booking->getKey());
        abort_unless($doc->act?->statuss === 'completed' && Signing::complete($doc), 409);
        $data = $doc->frozen()->snapshot();
        $contract = RentalAgreement::snapshot($doc->rental->agreement);
        $agreed = $contract['facts']['pricing'];
        abort_unless(($booking->pricing_snapshot['deductible_cents'] ?? null) === ($agreed['deductible_cents'] ?? null)
            && ($booking->pricing_snapshot['deductible_terms'] ?? []) == ($agreed['deductible_terms'] ?? []),
            409, __('deposit.conflict'));

        return [
            'inspection' => $data['inspection'], 'before' => $data['before']['inspection'],
            'differences' => $data['comparison'],
            'schema' => $data['schema'], 'handover' => $data['before']['number'],
            'contract' => $doc->rental->agreement->numurs, 'clauses' => ReturnInspection::clauses($contract),
            'number' => $doc->act->numurs, 'version' => $doc->act->versija,
        ];
    }
}
