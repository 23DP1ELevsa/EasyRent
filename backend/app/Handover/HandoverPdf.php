<?php

namespace App\Handover;

use App\Contracts\AgreementPdf;
use App\Models\NodosanasAkts;
use App\Signing\RentalDocument;
use App\Support\RentalPricing;
use Carbon\CarbonInterface;

final class HandoverPdf
{
    public const LABELS = [
        'km' => 'Nobraukums (km)', 'fuel' => 'Degviela (%)', 'charge' => 'Akumulatora uzlāde (%)',
        'body' => 'Virsbūve', 'frame' => 'Rāmis', 'hull' => 'Korpuss', 'interior' => 'Salons',
        'wheels' => 'Riepas un riteņi', 'cleanliness' => 'Tīrība', 'damage' => 'Bojājumi',
        'faults' => 'Brīdinājumi un defekti', 'keys' => 'Atslēgu skaits', 'documents' => 'Reģistrācijas dokumenti',
        'firstAid' => 'Aptieciņa', 'extinguisher' => 'Ugunsdzēšamais aparāts', 'triangle' => 'Avārijas zīme',
        'cable' => 'Uzlādes kabelis', 'helmet' => 'Ķivere', 'lock' => 'Slēdzene', 'vest' => 'Glābšanas veste',
        'front' => 'Priekšpuse', 'rear' => 'Aizmugure', 'left' => 'Kreisā puse', 'right' => 'Labā puse',
        'dashboard' => 'Mērinstrumentu panelis', 'brakes' => 'Bremzes', 'other' => 'Cits',
        'iznomatajs' => 'Iznomātājs', 'nomnieks' => 'Nomnieks',
    ];

    public static function time(?CarbonInterface $date): ?string
    {
        return $date?->toImmutable()->setTimezone(RentalPricing::ZONE)->format('d/m/y H:i');
    }

    public static function identity(array $contract): array
    {
        $vehicle = $contract['facts']['vehicle'];
        $sections = array_slice($contract['documents']['lv']['sections'], 0, 2);
        foreach ($sections as &$section) {
            $section['paragraphs'] = [];
        }
        unset($section);
        if (filled($vehicle['degvielas_veids'] ?? null) && $vehicle['degvielas_veids'] !== '-') {
            $sections[1]['fields'][] = ['Piedziņa', $vehicle['degvielas_veids']];
        }

        return $sections;
    }

    public static function captions(array $inspection): array
    {
        $photos = [];
        foreach ($inspection['photos'] as $i => $photo) {
            $photos[] = [
                'title' => ($i + 1).'. '.self::LABELS[$photo['category']].' · '.self::LABELS[$photo['role']],
                'caption' => implode(' · ', array_filter([$photo['location'], $photo['description']], 'filled')),
                'hash' => $photo['sha256'],
            ];
        }

        return $photos;
    }

    /** Freeze the display text as well as the structured baseline for a future return inspection. */
    public static function snapshot(RentalDocument $rental, NodosanasAkts $act, array $contract, array $inspection): array
    {
        $booking = $rental->booking;
        $vehicle = $contract['facts']['vehicle'];
        $schema = Inspection::schema($vehicle);
        $owner = $inspection['owner'];
        $client = $inspection['client'];
        $id = (int) $booking->getKey();
        $sections = self::identity($contract);
        $sections[] = [
            'title' => '3. Nodošanas laiks un vieta',
            'fields' => [
                ['Plānotā nodošana', self::time($booking->sakuma_laiks)],
                ['Atdošana', self::time($booking->beigu_laiks)],
                ['Nodošanas vieta', $owner['location']],
                ['Faktiskā nodošana', 'Otrā testa paraksta brīdī (skatīt gala pielikumu)'],
            ],
            'paragraphs' => $inspection['early'] ? ['Abas puses piekrīt agrākai nodošanai. Maksa un atdošanas laiks nemainās.'] : [],
        ];
        $readings = [];
        foreach ($schema['readings'] as $name) {
            $readings[] = [self::LABELS[$name], $owner[$name] ?? 'Nav norādīts'];
        }
        $sections[] = ['title' => '4. Apskates rezultāti', 'fields' => $readings, 'paragraphs' => array_map(
            fn ($key) => self::LABELS[$key].' · '.$owner[$key], $schema['conditions']
        )];
        $items = [];
        foreach ($schema['equipment'] as $key) {
            $items[] = [self::LABELS[$key], match ($owner[$key]) {
                'yes' => 'Ir nodots', 'no' => 'Nav nodots', default => $owner[$key],
            }];
        }
        foreach ($owner['extras'] ?? [] as $extra) {
            $items[] = ['Papildu aprīkojums', $extra];
        }
        $sections[] = ['title' => '5. Komplektācija', 'fields' => $items, 'paragraphs' => $items ? [] : ['Nav norādīta']];
        $sections[] = ['title' => '6. Pušu piezīmes', 'paragraphs' => [
            'Iznomātājs · '.($owner['notes'] ?? 'Nav norādītas'),
            'Nomnieks · '.($client['notes'] ?? 'Nav norādītas'),
            'Nomnieka norādītie bojājumi · '.($client['damage'] ?? 'Nav norādīti'),
        ]];
        $photos = self::captions($inspection);
        $sections[] = ['title' => '7. Fotofiksācija', 'paragraphs' => [
            $photos ? 'Fotogrāfiju uzņemšanas laiks nav apliecināts. SHA-256 attiecas uz glabāto fotoattēlu.' : 'Fotoattēli nav pievienoti.',
        ]];

        return [
            'id' => $id, 'version' => $act->versija, 'agreement' => $rental->agreement->sha256,
            'vehicle_id' => (int) $booking->transportlidzeklis_id, 'vehicle' => $vehicle,
            'planned' => $contract['facts']['start'], 'end' => $contract['facts']['end'],
            'parties' => $rental->parties(), 'inspection' => $inspection, 'schema' => $schema,
            'document' => [
                'locale' => 'lv', 'title' => 'Transportlīdzekļa nodošanas–pieņemšanas akts',
                'number' => $act->numurs, 'status' => 'DEMO  /  GAIDA PARAKSTUS',
                'reference' => 'Līgums '.$rental->agreement->numurs.' · Rezervācija #'.$id.' · Europe/Riga · v'.$act->versija,
                'warning' => 'Tikai testa režīms. Šī simulācija neveido kvalificētu elektronisko parakstu vai uzticamu laika zīmogu.',
                'sections' => $sections, 'photos' => $photos,
            ],
        ];
    }

    public static function render(NodosanasAkts $act, array $snapshot, ?array $signatures = null, ?string $sourceHash = null, ?string $actual = null): string
    {
        $document = $snapshot['document'];
        if ($signatures) {
            $document['status'] = 'DEMO  /  PARAKSTĪTS TESTA REŽĪMĀ';
        }
        foreach ($snapshot['inspection']['photos'] as $i => $photo) {
            $document['photos'][$i]['src'] = Photos::forPdf($act, $photo);
        }

        return AgreementPdf::render('contracts.v1', $document + compact('signatures', 'sourceHash', 'actual'));
    }
}
