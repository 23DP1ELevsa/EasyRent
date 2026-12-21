<?php

namespace App\Http\Controllers;

use App\Contracts\AgreementPdf;
use App\Contracts\RentalAgreement;
use App\Models\NomasLigums;
use App\Models\Rezervacija;
use App\Signing\RentalDocument;
use App\Signing\Signing;
use Illuminate\Http\Request;

final class NomasLigumsController extends Controller
{
    public function __invoke(Request $request, int $id, string $locale, ?string $format = null)
    {
        $actor = $request->user();
        $agreement = NomasLigums::findOrFail($id);
        $booking = Rezervacija::findOrFail($id);
        $allowed = match ($actor->loma) {
            'klients' => (int) $agreement->nomnieks_id === (int) $actor->getKey()
                && (int) $actor->klients?->getKey() === (int) $booking->klients_id,
            'pakalpojumu_sniedzejs' => $booking->apmaksas_statuss === 'apmaksata'
                && (int) $agreement->iznomatajs_id === (int) $actor->getKey(),
            'administrators' => $actor->hasVerifiedEmail(),
            default => false,
        };
        abort_unless($allowed, 404);

        $document = RentalAgreement::read($agreement, $locale);
        if ($format === 'pdf') {
            [$bytes, $digest] = AgreementPdf::download($agreement, $document, $locale);

            return response($bytes, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$agreement->numurs.'-'.$locale.'.pdf"',
                'X-Content-Type-Options' => 'nosniff',
                'X-Content-SHA256' => $digest,
                'Cache-Control' => 'private, no-store',
            ]);
        }

        return response()->json([
            'document' => $document, 'snapshot_sha256' => $agreement->sha256,
            'reservation_status' => $booking->reservation_status,
            'review' => $locale === 'lv' ? Signing::review(new RentalDocument($booking, $agreement), $actor) : null,
        ])->header('Cache-Control', 'private, no-store');
    }
}
