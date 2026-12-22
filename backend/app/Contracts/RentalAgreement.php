<?php

namespace App\Contracts;

use App\Models\NomasLigums;
use App\Models\Persona;
use App\Models\Rezervacija;
use App\Models\Transportlidzeklis;
use App\Support\DrivingLicence;
use Illuminate\Contracts\Encryption\DecryptException;

final class RentalAgreement
{
    // Issue only in the locked booking transaction. Never reconstruct old agreements on read.
    public static function issue(Rezervacija $booking, Transportlidzeklis $vehicle): void
    {
        $provider = $vehicle->sniedzejs;
        $client = $booking->klients->persona;
        $owner = $provider->persona;
        $location = $provider->publicPickupLocation();
        $record = new NomasLigums;
        $record->forceFill([
            'rezervacija_id' => $booking->getKey(),
            'numurs' => sprintf('ER-NL-%08d', $booking->getKey()),
            'versija' => TemplateV1::VERSION,
            'izveides_datums' => $booking->izveides_datums,
            'nomnieks_id' => $client->getKey(),
            'iznomatajs_id' => $owner->getKey(),
        ]);
        $facts = [
            'owner' => self::party($owner) + ['registration' => $provider->registracijas_numurs],
            'client' => self::party($client),
            'vehicle' => $booking->transporta_snapshot + $vehicle->only(['registracijas_numurs', DrivingLicence::FIELD]),
            'location' => implode(', ', array_filter([$location['address'], $location['city'], $location['postalCode']], 'strlen')),
            'start' => $booking->sakuma_laiks->toIso8601String(),
            'end' => $booking->beigu_laiks->toIso8601String(),
            'expires' => $booking->expires_at->toIso8601String(),
            'pricing' => $booking->pricing_snapshot,
        ];
        $documents = [];
        foreach (['lv', 'ru', 'en'] as $locale) {
            $documents[$locale] = TemplateV1::build($record, $facts, $locale);
        }
        $json = json_encode([
            'metadata' => self::metadata($record), 'facts' => $facts, 'documents' => $documents,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $record->saturs = $json;
        $record->sha256 = hash('sha256', $json);
        $record->saveOrFail();
    }

    private static function party(Persona $person): array
    {
        return [
            'name' => trim($person->vards.' '.$person->uzvards),
            'email' => $person->epasts,
            'phone' => $person->kontakttalrunis,
        ];
    }

    private static function metadata(NomasLigums $record): array
    {
        return [
            'id' => (int) $record->getKey(), 'number' => $record->numurs, 'version' => $record->versija,
            'created' => $record->izveides_datums->toIso8601String(),
            'client' => (int) $record->nomnieks_id, 'owner' => (int) $record->iznomatajs_id,
        ];
    }

    public static function read(NomasLigums $record, string $locale): array
    {
        return self::snapshot($record)['documents'][$locale] ?? abort(404);
    }

    public static function snapshot(NomasLigums $record): array
    {
        try {
            $json = $record->saturs;
            abort_unless(hash_equals($record->sha256, hash('sha256', $json)), 409);
            $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            abort_unless($data['metadata'] === self::metadata($record), 409);

            return $data;
        } catch (DecryptException|\JsonException) {
            abort(409);
        }
    }
}
