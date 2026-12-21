<?php

namespace Tests\Feature;

use App\Models\NomasLigums;
use App\Models\Persona;
use App\Models\Rezervacija;
use App\Models\Transportlidzeklis;
use App\Models\TransportliedzieklsVeids;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class NomasLigumsTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_anonymous_requests_require_authentication(): void
    {
        $this->getJson('/api/rezervacijas/1/ligums/lv')->assertUnauthorized();
        $this->getJson('/api/rezervacijas/1/ligums/lv/pdf')->assertUnauthorized();
    }

    public function test_both_parties_receive_the_original_after_stripe_and_edits(): void
    {
        $this->stripe();
        $path = $this->book();
        $url = "$path/ligums/lv";
        $before = $this->getJson($url)->assertOk()->assertJsonCount(20, 'document.sections')
            ->assertJsonPath('document.sections.3.rows.4.1', '235.00 EUR')
            ->assertJsonPath('document.sections.3.rows.1.1', '−15.00 EUR')
            ->assertJsonPath('document.sections.10.fields.0.1', '8.20 EUR')
            ->assertJsonPath('document.sections.2.fields.0.1', '16/12/26 15:05 (+02:00)')
            ->assertJsonPath('document.sections.0.parties.0.2.0.1', 'TEST123')
            ->assertDontSee('PRIVATE')->json('document');
        $this->assertStringNotContainsString('example.test', DB::table('nomas_ligums')->value('saturs'));
        $this->vehicle->update(['marka' => 'Changed', 'deposit_cents' => 0, 'papildu_tarifi' => null, 'dienas_nomas_cena' => '1']);
        $this->owner->update(['vards' => 'Changed']);
        $this->owner->pakalpojumuSniedzejs->update(['iela' => 'Changed']);
        $this->client->update(['uzvards' => 'Changed']);
        Sanctum::actingAs($this->owner->refresh());
        $this->getJson('/api/rezervacijas')->assertJsonPath('0.ligums', null);
        $this->getJson($url)->assertNotFound();
        $this->getJson("$url/pdf")->assertNotFound();
        Sanctum::actingAs($this->client->refresh());
        $this->postJson("$path/payment-intent")->assertOk()->assertJsonPath('status', 'succeeded');
        foreach ([$this->client, $this->owner] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/rezervacijas')->assertJsonPath('0.ligums.numurs', $before['number']);
            $response = $this->getJson($url)->assertOk()->assertJsonPath('reservation_status', 'confirmed');
            $this->assertSame($before, $response->json('document'));
            $this->getJson("$url/pdf")->assertOk();
        }
        $this->assertDatabaseCount('nomas_liguma_pdf', 1);
    }

    public function test_access_control_and_integrity_checks(): void
    {
        $this->stripe();
        $path = $this->book();
        $this->postJson("$path/payment-intent")->assertJsonPath('status', 'succeeded');
        $url = "$path/ligums/lv";
        $unverified = Persona::forceCreate(['loma' => 'administrators', 'epasts' => 'unchecked@example.test']);
        Sanctum::actingAs($unverified);
        $this->getJson($url)->assertForbidden();
        $this->getJson("$url/pdf")->assertForbidden();
        foreach (['klients', 'pakalpojumu_sniedzejs', 'administrators'] as $role) {
            $other = Persona::forceCreate(['loma' => $role, 'epasts' => "$role@example.test", 'email_verified_at' => now()]);
            Sanctum::actingAs($other);
            foreach ([$url, "$url/pdf"] as $path) {
                $this->getJson($path)->assertStatus($role === 'administrators' ? 200 : 404);
            }
        }
        $this->getJson(str_replace('/lv', '/fr', $url))->assertNotFound();
        DB::table('nomas_liguma_pdf')->update(['sha256' => str_repeat('0', 64)]);
        $this->getJson("$url/pdf")->assertConflict();
        $digest = NomasLigums::sole()->sha256;
        DB::table('nomas_ligums')->update(['sha256' => str_repeat('0', 64)]);
        $this->getJson($url)->assertConflict();
        DB::table('nomas_ligums')->update(['sha256' => $digest, 'versija' => 'changed']);
        $this->getJson($url)->assertConflict();
        DB::table('nomas_ligums')->update(['saturs' => 'damaged']);
        $this->getJson($url)->assertConflict();
        $this->getJson("$url/pdf")->assertConflict();
    }

    public function test_no_fictitious_limits_or_retention_terms_and_no_duplicate_on_cancel(): void
    {
        $this->vehicle->update(['deposit_cents' => 0, 'papildu_tarifi' => null]);
        $path = $this->book();
        $url = "$path/ligums/lv";
        $snapshot = $this->getJson($url)->assertOk()
            ->assertJsonMissingPath('document.sections.4.note')
            ->assertJsonMissingPath('document.sections.9.fields')
            ->assertJsonMissingPath('document.sections.10.fields')
            ->assertJsonPath('document.sections.3.rows.3.1', '0.00 EUR')
            ->assertJsonPath('document.sections.3.rows.4.1', '135.00 EUR')
            ->json('snapshot_sha256');
        $this->deleteJson($path)->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('reservation_status', 'cancelled')
            ->assertJsonPath('snapshot_sha256', $snapshot);
        $this->assertDatabaseCount('nomas_ligums', 1);
        $this->assertDatabaseCount('nomas_liguma_pdf', 0);
    }

    public function test_snapshot_failure_rolls_back_the_hold_and_deposit(): void
    {
        Sanctum::actingAs($this->client);
        $payload = $this->quoted($this->period);
        $event = 'eloquent.creating: '.NomasLigums::class;
        Event::listen($event, fn () => throw new \RuntimeException('Archive unavailable'));
        $this->postJson('/api/rezervacijas', $payload)->assertServerError();
        $this->assertDatabaseCount('rezervacija', 0);
        $this->assertDatabaseCount('drosibas_nauda', 0);
        $this->assertDatabaseCount('nomas_ligums', 0);
    }

    public function test_old_booking_has_no_invented_contract(): void
    {
        Sanctum::actingAs($this->client);
        $old = Rezervacija::create($this->period + [
            'klients_id' => $this->client->klients->getKey(), 'rezervacijas_datums' => today(),
            'apmaksas_statuss' => 'apmaksata', 'kopa_summa' => '42.33',
        ]);
        $path = '/api/rezervacijas/'.$old->getKey();
        $this->getJson($path)->assertOk()->assertJsonPath('ligums', null);
        $this->getJson("$path/ligums/lv")->assertNotFound();
        $this->assertDatabaseCount('nomas_ligums', 0);
    }

    public function test_rate_changes_require_a_new_quote_and_are_never_charged(): void
    {
        Sanctum::actingAs($this->client);
        $payload = $this->quoted($this->period);
        Sanctum::actingAs($this->owner);
        $url = '/api/transport/'.$this->vehicle->getKey();
        $this->putJson($url, ['papildu_tarifi' => ['late' => '-1']])->assertUnprocessable();
        $this->putJson($url, ['papildu_tarifi' => ['charge' => '0.55']])->assertOk();
        Sanctum::actingAs($this->client);
        $this->postJson('/api/rezervacijas', $payload)->assertConflict()
            ->assertJsonPath('settings.papildu_tarifi.charge', '0.55')->assertJsonPath('total', '235.00');
        $this->assertDatabaseCount('nomas_ligums', 0);
    }

    public function test_localised_pdfs_are_private_byte_stable_and_verifiable(): void
    {
        $this->vehicle->update(['deposit_terms' => str_repeat('Ш', 1990).'TESTEND', 'modelis' => str_repeat('W', 50)]);
        $this->client->update(['epasts' => str_repeat('W', 84).'@example.test', 'uzvards' => str_repeat('Ю', 50)]);
        $path = $this->book();
        foreach (['lv', 'ru', 'en'] as $lang) {
            $url = "$path/ligums/$lang";
            $this->getJson($url)->assertOk()->assertJsonPath('document.locale', $lang)->assertJsonCount(20, 'document.sections');
            $pdf = $this->getJson("$url/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $pdf->getContent());
            $this->assertStringContainsString('no-store', $pdf->headers->get('Cache-Control'));
            $pdf->assertHeader('X-Content-SHA256', hash('sha256', $pdf->getContent()));
            $this->assertSame($pdf->getContent(), $this->getJson("$url/pdf")->getContent());
        }
        $this->assertDatabaseCount('nomas_liguma_pdf', 3);
        $this->expectException(\LogicException::class);
        NomasLigums::sole()->forceFill(['versija' => '2'])->save();
    }
}
