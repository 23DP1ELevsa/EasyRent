<?php

namespace App\Signing;

use App\Contracts\RentalAgreement;
use App\Handover\HandoverPdf;
use App\Models\DokumentaParaksts;
use App\Support\RentalAvailability;
use Carbon\CarbonInterface;

final class HandoverDocument extends InspectionDocument
{
    public const TYPE = 'nodosanas_akts';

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
        if ($booking->transportlidzeklis->rezervacijas()->whereKeyNot($booking->getKey())
            ->whereNotNull('faktiskais_sakums')->whereNull('returned_at')->exists()) {
            return false;
        }
        $facts = RentalAgreement::snapshot($this->rental->agreement)['facts'];

        return $booking->sakuma_laiks->eq($facts['start']) && $booking->beigu_laiks->eq($facts['end']);
    }

    public function guardWindow(): void
    {
        abort_unless($this->available(), 409);
        $booking = $this->rental->booking;
        // A pre-existing booking may now overlap a delayed return.
        abort_if($booking->transportlidzeklis->rezervacijas()->whereKeyNot($booking->getKey())
            ->whereNotNull('faktiskais_sakums')->whereNull('returned_at')->lockForUpdate()->first(['rezervacija_id']),
            409, __('app.vehicleTimeConflict'));
        if ($this->early()) {
            RentalAvailability::checkPeriod($booking->transportlidzeklis, now(), $booking->sakuma_laiks, $booking);
        }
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
