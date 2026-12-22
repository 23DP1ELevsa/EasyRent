<?php

namespace App\Handover;

use App\Contracts\AgreementPdf;
use App\Models\NodosanasAkts;
use App\Signing\ReturnDocument;

final class ReturnPdf
{
    private static function display(mixed $value, bool $equipment): string
    {
        if (! $equipment) {
            return (string) ($value ?? '—');
        }

        return match ($value) {
            'yes' => 'Ir', 'no' => 'Nav', null => '—', default => (string) $value,
        };
    }

    public static function snapshot(ReturnDocument $doc, array $contract, array $inspection): array
    {
        $before = $doc->baseline();
        $schema = $before['schema'];
        $booking = $doc->rental->booking;
        $act = $doc->act;
        $owner = $inspection['owner'];
        $client = $inspection['client'];
        $initial = $before['inspection']['owner'];
        $comparison = ReturnInspection::comparison($before, $owner);
        $seconds = $booking->returned_at->timestamp - $booking->beigu_laiks->timestamp;
        $timing = match (true) {
            $seconds === 0 => 'Termiņā',
            $seconds < 0 => 'Pirms termiņa',
            default => 'Pēc termiņa',
        };
        $sections = HandoverPdf::identity($contract);
        $sections[] = [
            'title' => '3. Nomas laiks un vieta',
            'fields' => [
                ['Nodošanas akts', $before['number'].' · v'.$before['version']],
                ['Plānotais sākums', HandoverPdf::time($booking->sakuma_laiks)],
                ['Faktiskais sākums', HandoverPdf::time($booking->faktiskais_sakums)],
                ['Plānotā atdošana', HandoverPdf::time($booking->beigu_laiks)],
                ['Faktiskā atdošana', HandoverPdf::time($booking->returned_at)],
                ['Atdošana', $timing.($seconds ? ' · '.intdiv(abs($seconds), 60).' min '.(abs($seconds) % 60).' s' : '')],
                ['Atdošanas vieta', $owner['location']],
            ],
            'paragraphs' => ['Rezervācijas termiņš un samaksa netiek mainīti. Parakstīšanas laiks tiek reģistrēts atsevišķi.'],
        ];
        $rows = [];
        foreach (array_merge($schema['readings'], $schema['conditions'], $schema['equipment']) as $key) {
            $equipment = in_array($key, $schema['equipment'], true);
            $rows[] = [HandoverPdf::LABELS[$key], self::display($initial[$key] ?? null, $equipment),
                self::display($owner[$key] ?? null, $equipment)];
        }
        foreach (array_unique(array_merge($initial['extras'] ?? [], $owner['extras'] ?? [])) as $item) {
            $rows[] = ['Papildu aprīkojums', in_array($item, $initial['extras'] ?? [], true) ? $item : '—',
                in_array($item, $owner['extras'] ?? [], true) ? $item : '—'];
        }
        $summary = [];
        foreach ($comparison['delta'] as $name => $amount) {
            $summary[] = $name === 'km' ? "Nobrauktais attālums · $amount km"
                : HandoverPdf::LABELS[$name].' · izmaiņa '.sprintf('%+d', $amount).' procentpunkti';
        }
        $missing = $comparison['extras'];
        foreach ($comparison['missing'] as $key => $count) {
            $missing[] = HandoverPdf::LABELS[$key].' × '.$count;
        }
        $summary[] = 'Trūkstošais aprīkojums · '.($missing ? implode(', ', $missing) : 'Nav');
        $sections[] = ['title' => '4. Salīdzinošā apskate', 'comparison' => $rows, 'paragraphs' => $summary];
        $sections[] = ['title' => '5. Novērojumi un pušu piezīmes', 'paragraphs' => [
            'Nomnieka norādītie bojājumi pirms nomas · '.($before['inspection']['client']['damage'] ?? '—'),
            'Dabiskais nolietojums · '.($owner['wear'] ?? '—'),
            'Iespējamie jaunie bojājumi · '.$owner['damage'],
            'Pārmērīgs piesārņojums · '.($owner['excessDirt'] ?? '—'),
            'Citi iespējamie pārkāpumi · '.($owner['violation'] ?? '—'),
            'Iznomātāja piezīmes · '.($owner['notes'] ?? '—'),
            'Nomnieka norādītie bojājumi · '.($client['damage'] ?? '—'),
            'Nomnieka piezīmes · '.($client['notes'] ?? '—'),
        ]];
        $claim = isset($owner['claimAmount']) ? [
            'Iznomātāja sākotnējā prasījuma summa · '.$owner['claimAmount'].' EUR',
            'Pamatojums · '.$owner['claimReason'],
            'Līguma sadaļa · '.ReturnInspection::clauses($contract)[$owner['clause']]['lv'],
        ] : ['Iznomātājs nav norādījis sākotnējo prasījumu.'];
        if ($client['objection'] ?? false) {
            $claim[] = 'Nomnieks norāda uz domstarpībām. Nepieciešama atsevišķa izvērtēšana.';
        }
        $claim[] = 'Paraksts apliecina atdošanas faktu un fiksē pušu teikto. Tas neapliecina vainu vai piekrišanu prasījumam, maksājumam vai ieturējumam no drošības naudas.';
        $sections[] = ['title' => '6. Sākotnējais prasījums un iebildumi', 'paragraphs' => $claim];
        $photos = [];
        foreach (['Pirms nomas' => $before['inspection'], 'Atdodot' => $inspection] as $stage => $data) {
            foreach (HandoverPdf::captions($data) as $caption) {
                $caption['title'] = $stage.' · '.$caption['title'];
                $photos[] = $caption;
            }
        }
        $sections[] = ['title' => '7. Fotofiksācija', 'paragraphs' => [
            $photos ? 'Uzņemšanas laiks nav apliecināts. SHA-256 attiecas uz glabāto fotoattēlu.' : 'Fotoattēli nav pievienoti.',
        ]];

        return [
            'id' => (int) $booking->getKey(), 'version' => $act->versija, 'agreement' => $doc->rental->agreement->sha256,
            'parties' => $doc->parties(), 'started' => $booking->faktiskais_sakums->toISOString(),
            'received' => $booking->returned_at->toISOString(), 'before' => $before,
            'inspection' => $inspection, 'schema' => $schema, 'comparison' => $comparison,
            'document' => [
                'locale' => 'lv', 'title' => 'Transportlīdzekļa atdošanas–pieņemšanas akts',
                'number' => $act->numurs, 'status' => 'DEMO  /  GAIDA PARAKSTUS',
                'reference' => 'Līgums '.$doc->rental->agreement->numurs.' · Rezervācija #'.$booking->getKey().' · Europe/Riga · v'.$act->versija,
                'warning' => 'Tikai testa režīms. Šī simulācija neveido kvalificētu elektronisko parakstu vai uzticamu laika zīmogu.',
                'sections' => $sections, 'photos' => $photos,
            ],
        ];
    }

    public static function render(NodosanasAkts $act, array $snapshot, ?array $signatures = null, ?string $sourceHash = null): string
    {
        $document = $snapshot['document'];
        if ($signatures) {
            $document['status'] = 'DEMO  /  PARAKSTĪTS TESTA REŽĪMĀ';
        }
        $original = NodosanasAkts::findOrFail($act->getKey());
        $i = 0;
        foreach ($snapshot['before']['inspection']['photos'] as $photo) {
            $document['photos'][$i++]['src'] = Photos::forPdf($original, $photo);
        }
        foreach ($snapshot['inspection']['photos'] as $photo) {
            $document['photos'][$i++]['src'] = Photos::forPdf($act, $photo);
        }

        return AgreementPdf::render('contracts.v1', $document + compact('signatures', 'sourceHash'));
    }
}
