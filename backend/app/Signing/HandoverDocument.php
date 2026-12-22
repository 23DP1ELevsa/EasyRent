<?php

namespace App\Signing;

use App\Contracts\RentalAgreement;
use App\Handover\HandoverPdf;
use App\Handover\Photos;
use App\Models\DokumentaParaksts;
use App\Models\NodosanasAkts;
use App\Models\NodosanasVersija;
use App\Models\Persona;
use App\Models\Rezervacija;
use App\Models\Transportlidzeklis;
use App\Support\RentalAvailability;
use Carbon\CarbonInterface;

final class HandoverDocument implements OnSigningCompleted, SignableDocument
{
    public const TYPE = 'nodosanas_akts';

    public function __construct(public readonly RentalDocument $rental, public readonly ?NodosanasAkts $act) {}

    public static function load(int $id, bool $lock = false): static
    {
        if ($lock) {
            // Same lock order as new reservations and calendar blocks.
            $vehicle = Rezervacija::findOrFail($id)->transportlidzeklis_id;
            Transportlidzeklis::lockForUpdate()->findOrFail($vehicle);
        }
        $rental = RentalDocument::load($id, $lock);
        $act = NodosanasAkts::when($lock, fn ($q) => $q->lockForUpdate())->find($id);

        return new self($rental, $act);
    }

    public function role(Persona $user): ?string
    {
        return $this->rental->role($user);
    }

    public function parties(): array
    {
        return $this->rental->parties();
    }

    public function deadline(): CarbonInterface
    {
        return $this->rental->deadline();
    }

    public function opens(): CarbonInterface
    {
        return $this->rental->booking->sakuma_laiks->toImmutable()->subMinutes(config('signing.early_minutes'));
    }

    public function early(): bool
    {
        return $this->rental->booking->sakuma_laiks->isFuture();
    }

    public function available(): bool
    {
        $booking = $this->rental->booking;
        if ($booking->faktiskais_sakums || $this->opens()->isFuture() || ! $this->rental->readyForHandover()) {
            return false;
        }
        $facts = RentalAgreement::snapshot($this->rental->agreement)['facts'];

        return $booking->sakuma_laiks->eq($facts['start']) && $booking->beigu_laiks->eq($facts['end']);
    }

    public function guardWindow(): void
    {
        abort_unless($this->available(), 409);
        $booking = $this->rental->booking;
        if ($this->early()) {
            RentalAvailability::checkPeriod($booking->transportlidzeklis, now(), $booking->sakuma_laiks, $booking);
        }
    }

    public function eligible(): bool
    {
        return $this->act?->statuss === 'signing' && $this->available();
    }

    public function version(): array
    {
        abort_unless(in_array($this->act?->statuss, ['signing', 'completed'], true), 409);

        return [
            'dokumenta_tips' => self::TYPE,
            'dokuments_id' => (int) $this->act->getKey(),
            'versija' => (string) $this->act->versija,
        ];
    }

    public function frozen(?int $version = null, bool $withPdf = false): NodosanasVersija
    {
        abort_unless($this->act, 404);
        $row = $this->act->versijas()->where('versija', $version ?? $this->act->versija)
            ->when(! $withPdf, fn ($q) => $q->select('rezervacija_id', 'versija', 'saturs', 'sha256', 'pdf_sha256'))
            ->firstOrFail();
        $data = $row->snapshot();
        RentalAgreement::snapshot($this->rental->agreement);
        abort_unless($data['agreement'] === $this->rental->agreement->sha256
            && $data['parties'] === $this->parties() && $data['document']['number'] === $this->act->numurs, 409);

        return $row;
    }

    public function binding(): array
    {
        $row = $this->frozen(withPdf: true);
        $row->original();
        $inspection = $row->snapshot()['inspection'];
        abort_unless($this->act->apskate === $inspection, 409);
        foreach ($inspection['photos'] as $photo) {
            Photos::load($this->act, $photo);
        }

        return $this->version() + [
            'numurs' => $this->act->numurs, 'snapshot_sha256' => $row->sha256,
            'sha256' => $row->pdf_sha256, 'is_demo' => true,
        ];
    }

    public function complete(DokumentaParaksts $last): void
    {
        $this->guardWindow();
        $booking = $this->rental->booking;
        abort_if($last->parakstits->lt($booking->sakuma_laiks) && ! $this->act->apskate['early'], 409);
        $booking->faktiskais_sakums = $last->parakstits;
        $booking->saveOrFail();
        $this->act->statuss = 'completed';
        $this->act->record($last->loma, $last->persona_id, 'completed', ['operation' => $last->operacija_id]);
    }

    public function finalPdf(array $signatures, string $sourceHash): string
    {
        return HandoverPdf::render($this->act, $this->frozen()->snapshot(), $signatures, $sourceHash,
            HandoverPdf::time($this->rental->booking->faktiskais_sakums));
    }
}
