<?php

namespace App\Identity;

use App\Models\IdentitatesVerifikacija;

final class DemoEid implements IdentityProvider
{
    public function begin(int $personaId, string $sessionId): string
    {
        return 'DEMO-'.strtoupper(bin2hex(random_bytes(4)));
    }

    public function resolve(IdentitatesVerifikacija $session, string $action): VerificationOutcome
    {
        return match ($action) {
            'confirm' => VerificationOutcome::Verified,
            'cancel' => VerificationOutcome::Cancelled,
            'simulate_error' => VerificationOutcome::Error,
            default => abort(422),
        };
    }
}
