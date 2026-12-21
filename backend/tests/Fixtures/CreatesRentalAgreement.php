<?php

namespace Tests\Fixtures;

use App\Models\Persona;
use App\Models\Transportlidzeklis;
use App\Models\TransportliedzieklsVeids;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

trait CreatesRentalAgreement
{
    private Persona $client;

    private Persona $owner;

    private Transportlidzeklis $vehicle;

    private array $period;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(now()->setDate(2026, 12, 1)->startOfDay());
        $this->client = Persona::forceCreate([
            'loma' => 'klients', 'epasts' => 'client@example.test', 'email_verified_at' => now(),
            'vards' => 'Ирина', 'uzvards' => 'Тестова', 'kontakttalrunis' => '+37100000000',
        ]);
        $this->client->klients()->create([]);
        $this->owner = Persona::forceCreate([
            'loma' => 'pakalpojumu_sniedzejs', 'epasts' => 'owner@example.test', 'email_verified_at' => now(),
            'vards' => 'SIA', 'uzvards' => 'Īres pārbaude',
        ]);
        $this->vehicle = $this->owner->pakalpojumuSniedzejs()->create([
            'iela' => 'Pārbaudes iela', 'pilseta' => 'Rīga', 'majas_numurs' => '1',
            'dzivokla_numurs' => 'PRIVATE', 'registracijas_numurs' => 'TEST123',
        ])->transportlidzekli()->create([
            'veids_id' => TransportliedzieklsVeids::create(['nosaukums' => 'Auto', 'tips' => 'auto'])->getKey(),
            'marka' => 'Test', 'modelis' => 'Model', 'registracijas_numurs' => 'TEST-1', 'adrese' => 'PRIVATE',
            'statuss' => 'pieejams', 'dienas_nomas_cena' => '50.00', 'discounts_enabled' => true,
            'deposit_cents' => 10000, 'deposit_terms' => 'Pārbaude pie atdošanas.',
            'papildu_tarifi' => ['late' => '8.20', 'fuel' => '2.10'],
        ]);
        $this->vehicle->discounts()->create(['minimum_hours' => 72, 'unit' => 'day', 'percent' => 10]);
        $this->period = [
            'transportlidzeklis_id' => $this->vehicle->getKey(),
            'sakuma_laiks' => '2026-12-16T13:05:00Z', 'beigu_laiks' => '2026-12-19T13:05:00Z',
        ];
    }

    private function book(): string
    {
        Sanctum::actingAs($this->client);
        $payload = $this->quoted($this->period);
        $response = $this->postJson('/api/rezervacijas', $payload)->assertCreated()
            ->assertJsonPath('ligums.versija', '1.0')->assertJsonPath('ligums.datums', '01/12/26 02:00')
            ->assertJsonMissingPath('ligums.saturs')->assertJsonMissingPath('ligums.nomnieks_id');
        $this->postJson('/api/rezervacijas', $payload)->assertConflict();
        $this->assertDatabaseCount('nomas_ligums', 1);

        return '/api/rezervacijas/'.$response->json('rezervacija_id');
    }
}
