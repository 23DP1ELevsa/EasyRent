<?php

namespace App\Identity;

use App\Models\IdentitatesVerifikacija;

final class DemoSmartId implements IdentityProvider
{
    public function begin(int $personaId, string $sessionId): string
    {
        return sprintf('%04d', random_int(0, 9999));
    }

    public function resolve(IdentitatesVerifikacija $session, string $action): VerificationOutcome
    {
        return match ($action) {
            'confirm' => VerificationOutcome::Verified,
            'reject' => VerificationOutcome::Rejected,
            'cancel' => VerificationOutcome::Cancelled,
            'simulate_error' => VerificationOutcome::Error,
            default => abort(422),
        };
    }
}
