<?php

namespace App\Contracts;

use App\Models\NomasLigums;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Contracts\Encryption\DecryptException;

final class AgreementPdf
{
    public static function download(NomasLigums $agreement, array $document, string $locale): array
    {
        // Keep rendering off the Stripe/booking path. The unique index settles races
        // between two first downloads, including differences in PDF creation dates.
        $binding = $agreement->sha256.'-'.$locale."\n";
        $file = $agreement->faili()->firstOrCreate(['valoda' => $locale], function () use ($agreement, $document, $binding) {
            $view = match ($agreement->versija) {
                TemplateV1::VERSION => 'contracts.v1',
                default => abort(409),
            };
            $bytes = self::render($view, $document);

            return ['saturs' => $binding.$bytes, 'sha256' => hash('sha256', $bytes)];
        });
        try {
            $payload = $file->saturs;
        } catch (DecryptException) {
            abort(409);
        }
        $bytes = substr($payload, strlen($binding));
        abort_unless(str_starts_with($payload, $binding) && hash_equals($file->sha256, hash('sha256', $bytes)), 409);

        return [$bytes, $file->sha256];
    }

    public static function completed(NomasLigums $agreement, array $signatures, string $sourceHash): string
    {
        abort_unless($agreement->versija === TemplateV1::VERSION, 409);
        $document = RentalAgreement::read($agreement, 'lv');
        $document['status'] = 'DEMO  /  PARAKSTĪTS TESTA REŽĪMĀ';

        return self::render('contracts.v1', $document + compact('signatures', 'sourceHash'));
    }

    private static function render(string $view, array $document): string
    {
        $pdf = new Dompdf(new Options([
            'defaultFont' => 'DejaVu Sans',
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'isFontSubsettingEnabled' => true,
            'chroot' => [base_path('vendor/dompdf/dompdf/lib/fonts')],
        ]));
        $pdf->setPaper('A4');
        $pdf->loadHtml(view($view, $document)->render(), 'UTF-8');
        $pdf->render();
        $canvas = $pdf->getCanvas();
        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $canvas->page_text(502, 800, '{PAGE_NUM} / {PAGE_COUNT}', $font, 9, [0.12, 0.21, 0.32]);

        return $pdf->output();
    }
}
