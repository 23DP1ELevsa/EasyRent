<?php

namespace App\Signing;

use App\Contracts\AgreementPdf;
use App\Contracts\RentalAgreement;
use App\Models\NomasLigums;
use App\Models\Persona;
use App\Models\Rezervacija;
use Carbon\CarbonInterface;

final class RentalDocument implements SignableDocument
{
    public const TYPE = 'nomas_ligums';

    public function __construct(public readonly Rezervacija $booking, public readonly NomasLigums $agreement) {}

    public static function load(int $id, bool $lock = false): static
    {
        $booking = Rezervacija::when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
        if ($lock) {
            // Read the current decision even if the transaction took a snapshot
            // before waiting for the vehicle and reservation locks.
            $booking->setRelation('claim', $booking->claim()->lockForUpdate()->first());
        }
        $agreement = NomasLigums::when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);

        return new self($booking, $agreement);
    }

    public function version(): array
    {
        return [
            'dokumenta_tips' => self::TYPE,
            'dokuments_id' => (int) $this->agreement->getKey(),
            'versija' => $this->agreement->versija,
        ];
    }

    public function binding(): array
    {
        $lv = RentalAgreement::read($this->agreement, 'lv');
        [, $hash] = AgreementPdf::download($this->agreement, $lv, 'lv');

        return $this->version() + [
            'numurs' => $this->agreement->numurs,
            'snapshot_sha256' => $this->agreement->sha256,
            'sha256' => $hash, 'is_demo' => true,
        ];
    }

    public function parties(): array
    {
        return [
            'nomnieks' => (int) $this->agreement->nomnieks_id,
            'iznomatajs' => (int) $this->agreement->iznomatajs_id,
        ];
    }

    public function role(Persona $user): ?string
    {
        $parties = $this->parties();

        return match (true) {
            $user->loma === 'klients' && $parties['nomnieks'] === (int) $user->getKey()
                && (int) $user->klients?->getKey() === (int) $this->booking->klients_id => 'nomnieks',
            $user->loma === 'pakalpojumu_sniedzejs' && $parties['iznomatajs'] === (int) $user->getKey()
                && (int) $user->pakalpojumuSniedzejs?->getKey() === (int) $this->booking->transportlidzeklis->sniedzejs_id => 'iznomatajs',
            default => null,
        };
    }

    public function eligible(): bool
    {
        // expires_at only limits the unpaid hold. A paid booking lasts until return.
        return $this->booking->apmaksas_statuss === 'apmaksata'
            && ! $this->booking->no_show_reported_at
            && ! $this->booking->cancelled_at && ! $this->booking->expired_at
            && ($this->booking->claim?->kind !== 'cancellation' || $this->booking->claim->cancellationClosedWithoutRefund())
            && $this->deadline()->isFuture();
    }

    public function deadline(): CarbonInterface
    {
        return $this->booking->beigu_laiks;
    }

    public function readyForHandover(): bool
    {
        return Signing::enabled() && $this->eligible() && Signing::complete($this);
    }

    public function finalPdf(array $signatures, string $sourceHash): string
    {
        return AgreementPdf::completed($this->agreement, $signatures, $sourceHash);
    }
}
