<?php

namespace App\Signing;

use App\Models\Persona;
use Carbon\CarbonInterface;

interface SignableDocument
{
    /** Lock the reservation and document before changes, including the first session. */
    public static function load(int $id, bool $lock = false): static;

    /** Unique identity of a frozen version, shared by both parties and all translations. */
    public function version(): array;

    public function binding(): array;

    /** Map signing roles to the original account IDs. */
    public function parties(): array;

    public function role(Persona $user): ?string;

    public function eligible(): bool;

    public function deadline(): ?CarbonInterface;

    public function finalPdf(array $signatures, string $sourceHash): string;
}
