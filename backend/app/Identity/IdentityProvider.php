<?php

namespace App\Identity;

use App\Models\IdentitatesVerifikacija;

interface IdentityProvider
{
    public function begin(int $personaId, string $sessionId): string;

    public function resolve(IdentitatesVerifikacija $session, string $action): VerificationOutcome;
}
