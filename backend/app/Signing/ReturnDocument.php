<?php

namespace App\Signing;

use App\Handover\ReturnPdf;
use App\Models\AtdosanasAkts;
use App\Models\DokumentaParaksts;
use App\Models\NodosanasVersija;
use Carbon\CarbonInterface;

final class ReturnDocument extends InspectionDocument
{
    public const TYPE = 'atdosanas_akts';

    protected const ACT = AtdosanasAkts::class;

    private ?array $source = null;

    public function deadline(): ?CarbonInterface
    {
        // Only the individual Smart-ID / eID challenge expires.
        return null;
    }

    public function available(): bool
    {
        $booking = $this->rental->booking;

        return Signing::enabled() && $booking->apmaksas_statuss === 'apmaksata'
            && ! $booking->cancelled_at && ! $booking->expired_at && ! $booking->return_signed_at
            && $booking->faktiskais_sakums && ! $booking->faktiskais_sakums->isFuture()
            && $this->act?->statuss !== 'completed';
    }

    public function guardWindow(): void
    {
        abort_unless($this->available(), 409);
        $this->baseline();
    }

    /** Verify the signed source, including its photos, independently of its old signing deadline. */
    public function baseline(): array
    {
        if ($this->source !== null) {
            return $this->source;
        }
        $booking = $this->rental->booking;
        $handover = HandoverDocument::load($booking->getKey());
        abort_unless($booking->faktiskais_sakums && $handover->act?->statuss === 'completed'
            && Signing::complete($this->rental) && Signing::complete($handover), 409);
        $row = $handover->frozen();
        $source = $row->snapshot();
        $last = DokumentaParaksts::where($handover->version())->where('is_demo', true)->max('parakstits');
        abort_unless($booking->faktiskais_sakums->eq($last)
            && $source['vehicle_id'] === (int) $booking->transportlidzeklis_id
            && $booking->sakuma_laiks->eq($source['planned']) && $booking->beigu_laiks->eq($source['end']), 409);

        if ($booking->returned_at) {
            $receipt = $this->act?->vesture()->where('notikums', 'receive')->first();
            abort_unless($booking->returned_at->gte($booking->faktiskais_sakums)
                && $receipt && $receipt->izmainas['received'] === $booking->returned_at->toISOString(), 409);
        }

        return $this->source = [
            'number' => $handover->act->numurs, 'version' => $row->versija, 'hash' => $row->sha256,
            'schema' => $source['schema'], 'inspection' => $source['inspection'],
        ];
    }

    public function receive(): string
    {
        $booking = $this->rental->booking;
        abort_if($booking->returned_at, 409);
        $booking->returned_at = now()->startOfSecond();
        $booking->saveOrFail();

        return $booking->returned_at->toISOString();
    }

    public function frozen(?int $version = null, bool $withPdf = false): NodosanasVersija
    {
        $row = parent::frozen($version, $withPdf);
        $data = $row->snapshot();
        $booking = $this->rental->booking;
        abort_unless($data['before'] === $this->baseline()
            && $data['started'] === $booking->faktiskais_sakums->toISOString()
            && $booking->returned_at && $data['received'] === $booking->returned_at->toISOString(), 409);

        return $row;
    }

    public function complete(DokumentaParaksts $last): void
    {
        $this->guardWindow();
        $booking = $this->rental->booking;
        abort_unless($booking->returned_at && $booking->returned_at->lte($last->parakstits), 409);
        $booking->return_signed_at = $last->parakstits;
        $booking->saveOrFail();
        $this->act->statuss = 'completed';
        $this->act->record($last->loma, $last->persona_id, 'completed', ['operation' => $last->operacija_id]);

        // No Stripe request, admission of liability or deduction follows from the signatures.
        $payment = $booking->maksajumi()->lockForUpdate()->first();
        $deposit = $booking->deposit()->lockForUpdate()->first();
        if ($deposit?->statuss === 'paid') {
            abort_unless($deposit->matchesPayment($booking, $payment) && ! $deposit->retained_cents, 409);
            $deposit->transition('awaiting_return', event: 'completed');
        }
    }

    public function finalPdf(array $signatures, string $sourceHash): string
    {
        return ReturnPdf::render($this->act, $this->frozen()->snapshot(), $signatures, $sourceHash);
    }
}
