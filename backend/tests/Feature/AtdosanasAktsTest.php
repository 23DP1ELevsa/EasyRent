<?php

namespace Tests\Feature;

use App\Models\AtdosanasAkts;
use App\Models\DrosibasNauda;
use App\Models\Persona;
use App\Models\Rezervacija;
use App\Support\RentalAvailability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Fixtures\CreatesHandover;
use Tests\TestCase;

final class AtdosanasAktsTest extends TestCase
{
    use CreatesHandover, RefreshDatabase;

    private string $base;

    private function startRental(bool $photos = false, ?\Closure $beforeHandover = null): Rezervacija
    {
        $booking = $this->prepare();
        if ($beforeHandover) {
            $beforeHandover($booking);
        }
        $this->base = dirname($this->path);
        $url = "$this->base/atdosana";
        $this->postJson($url, ['action' => 'receive', 'revision' => 0])->assertConflict();
        if ($booking->deposit) {
            $this->postJson("$this->base/deposit/complete")->assertConflict();
        }
        if ($photos) {
            $this->photo(0)->assertOk();
        }
        $this->edit('submit', (int) $photos, ['fuel' => 75] + $this->fields)->assertOk();
        Sanctum::actingAs($this->client);
        $this->edit('approve', 1 + (int) $photos, ['damage' => 'Old scratch'])->assertOk();
        $this->sign();
        $this->getJson($url)->assertJsonPath('available', false);
        Sanctum::actingAs($this->owner);
        $this->sign();
        $this->path = $url;
        $this->getJson($url)->assertOk()->assertJsonPath('available', true)
            ->assertJsonPath('before.owner.fuel', 75)->assertJsonPath('before.client.damage', 'Old scratch');
        $this->fields['km'] += 80;
        $this->fields['extras'] = [];

        return $booking->refresh();
    }

    private function photo(int $revision)
    {
        return $this->postJson($this->path, [
            'action' => 'upload', 'category' => 'front', 'file' => UploadedFile::fake()->image('photo.jpeg', 600, 900),
            'revision' => $revision,
        ]);
    }

    private function act(string $action, int $revision, array $additional = [])
    {
        return $this->postJson($this->path, compact('action', 'revision') + $additional);
    }

    private function sign(string $method = 'smart_id'): void
    {
        $session = $this->begin($this->path, 'review', $method);
        if ($method === 'eid') {
            foreach (['connect', 'check'] as $action) {
                $this->postJson($session, compact('action'))->assertOk();
            }
        }
        $this->postJson($session, ['action' => 'confirm'])->assertOk();
    }

    public function test_overdue_blocks_new_reservations_until_physical_return_and_refund_requires_both_signatures(): void
    {
        $booking = $this->startRental();
        $this->travelTo($booking->beigu_laiks->copy()->addHour());
        $this->getJson($this->path)->assertJsonPath('overdue', true);
        $period = fn () => RentalAvailability::overlapping($this->vehicle->rezervacijas(), now(), now()->addDay())->blocking()->exists();
        $this->assertTrue($period());
        $range = '/api/transport/'.$this->vehicle->getKey().'/calendar?from=2026-12-19&until=2026-12-21';
        $this->getJson($range)->assertOk()->assertJsonPath('events.0.status', 'overdue');
        $this->act('submit', 0, ['fields' => $this->fields])->assertConflict();
        $this->act('receive', 0, ['returned_at' => now()])->assertUnprocessable();
        $this->act('receive', 0)->assertOk()->assertJsonPath('actual', now()->toISOString());
        $this->act('receive', 1)->assertConflict();
        $this->assertFalse($period());
        $this->assertEquals($booking->beigu_laiks, $booking->fresh()->beigu_laiks);
        $this->assertSame($booking->pricing_snapshot, $booking->fresh()->pricing_snapshot);
        $this->postJson("$this->base/deposit/complete")->assertConflict();
        $this->act('submit', 1, ['fields' => $this->fields])->assertOk();
        Sanctum::actingAs($this->client);
        $this->act('approve', 2, ['fields' => []])->assertOk();
        $this->sign('eid');
        $this->assertSame('paid', DrosibasNauda::sole()->statuss);
        Sanctum::actingAs($this->owner);
        $this->travel(2)->days();
        $this->sign();
        $this->assertTrue($booking->fresh()->returned_at->lt($booking->fresh()->return_signed_at));
        $this->assertSame('awaiting_return', DrosibasNauda::sole()->statuss);
        $this->getJson("$this->path/paraksti/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->act('revise', 4, ['reason' => 'again'])->assertConflict();
        $this->postJson("$this->base/deposit/refund")->assertOk();
        $this->postJson("$this->base/deposit/refund")->assertConflict();
    }

    public function test_return_without_deposit_and_immutable_receipt(): void
    {
        $this->vehicle->update(['deposit_cents' => 0, 'deposit_terms' => null]);
        $booking = $this->startRental();
        $this->act('receive', 0)->assertOk();
        $booking->forceFill(['returned_at' => now()->addHour()])->save();
        $this->act('submit', 1, ['fields' => $this->fields])->assertConflict();
        $booking->forceFill(['returned_at' => now()])->save();
        $this->act('submit', 1, ['fields' => $this->fields])->assertOk();
        Sanctum::actingAs($this->client);
        $this->act('approve', 2, ['fields' => []])->assertOk();
        $this->sign();
        Sanctum::actingAs($this->owner);
        $this->sign();
        $this->assertNotNull($booking->fresh()->return_signed_at);
        $this->assertDatabaseCount('drosibas_nauda', 0);
        config(['signing.mode' => 'off']);
        $this->getJson("$this->path/paraksti/pdf")->assertOk();
    }

    public function test_on_time_return_records_receipt_even_if_completion_has_to_be_retried(): void
    {
        $booking = $this->startRental();
        $this->travelTo($booking->beigu_laiks);
        $this->act('receive', 0)->assertOk()->assertJsonPath('actual', $booking->beigu_laiks->toISOString());
        $this->act('submit', 1, ['fields' => $this->fields])->assertOk();
        Sanctum::actingAs($this->client);
        $this->act('approve', 2, ['fields' => []])->assertOk();
        $this->sign();
        Sanctum::actingAs($this->owner);
        $session = $this->begin($this->path, 'review');
        $booking->maksajumi()->update(['sync_until' => now()->addMinute()]);
        $this->postJson($session, ['action' => 'confirm'])->assertConflict();
        $this->assertSame('paid', DrosibasNauda::sole()->statuss);
        $this->assertNull($booking->fresh()->return_signed_at);
        $this->assertTrue($booking->fresh()->returned_at->eq($booking->beigu_laiks));
        $this->getJson("$this->path/paraksti")->assertJsonPath('count', 1);
        $booking->maksajumi()->update(['sync_until' => null]);
        $this->postJson($session, ['action' => 'confirm'])->assertOk();
        $this->postJson($session, ['action' => 'confirm'])->assertConflict();
        $this->assertSame(1, DrosibasNauda::sole()->history()->where('event', 'completed')->count());
        DB::table('atdosanas_versija')->update(['saturs' => 'corrupt']);
        $this->getJson($this->path)->assertConflict();
        $this->postJson("$this->base/deposit/refund")->assertConflict();
    }

    public function test_existing_future_reservation_survives_delay_and_cannot_start_until_receipt(): void
    {
        $next = null;
        $first = $this->startRental(beforeHandover: function ($booking) use (&$next) {
            Sanctum::actingAs($this->client);
            $payload = $this->quoted([
                'transportlidzeklis_id' => $this->vehicle->getKey(),
                'sakuma_laiks' => $booking->beigu_laiks->copy()->addHour()->toISOString(),
                'beigu_laiks' => $booking->beigu_laiks->copy()->addDays(2)->toISOString(),
            ]);
            $id = $this->postJson('/api/rezervacijas', $payload)->assertCreated()->json('rezervacija_id');
            $next = "/api/rezervacijas/$id";
            $this->postJson("$next/payment-intent")->assertOk();
            foreach ([$this->client, $this->owner] as $actor) {
                Sanctum::actingAs($actor);
                $this->postJson($this->begin("$next/ligums", 'lv'), ['action' => 'confirm'])->assertOk();
            }
        });
        $this->travelTo($first->beigu_laiks->copy()->addMinutes(61));
        $vehicle = '/api/transport/'.$this->vehicle->getKey();
        $range = '?from=2026-12-19&until=2026-12-24';
        $this->getJson("$vehicle/calendar$range")->assertJsonPath('events.1.conflict', true);
        $this->getJson('/api/rezervacijas')->assertOk()->assertJsonPath('0.return_conflict', true);
        $this->getJson("$vehicle/availability$range")->assertJsonPath('days.2026-12-23.status', 'busy');
        $this->getJson("$next/nodosana")->assertJsonPath('available', false);
        $draft = ['action' => 'save', 'revision' => 0, 'fields' => []];
        $this->postJson("$next/nodosana", $draft)->assertConflict();
        $this->act('receive', 0)->assertOk();
        $this->getJson("$vehicle/availability$range")->assertJsonPath('days.2026-12-23.status', 'free');
        $this->getJson('/api/rezervacijas')->assertJsonPath('0.return_conflict', false)
            ->assertJsonPath('0.reservation_status', 'confirmed');
        $this->postJson("$next/nodosana", $draft)->assertOk();
    }

    public function test_early_return_versioned_evidence_objections_claim_and_integrity(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('Enable ext-gd for photo tests.');
        }
        $booking = $this->startRental(true);
        $this->travel(1)->hours();
        $this->act('save', 0, ['fields' => ['wear' => 'Tyres']])->assertOk();
        $this->act('save', 0, ['fields' => []])->assertConflict();
        $this->photo(1)->assertOk();
        Sanctum::actingAs($this->client);
        $this->getJson($this->path)->assertJsonMissingPath('inspection');
        $this->act('receive', 2)->assertConflict();
        Sanctum::actingAs($this->owner);
        $this->act('receive', 2)->assertOk();
        foreach ([['km' => 2], ['fuel' => null], ['claimAmount' => '8.20'], ['claimAmount' => '4.321'],
            ['claimAmount' => '6', 'claimReason' => 'bad', 'clause' => 500], ['charge' => 12]] as $bad) {
            $this->act('submit', 3, ['fields' => $bad + $this->fields])->assertUnprocessable();
        }
        $fields = ['claimAmount' => '8.20', 'claimReason' => 'Fuel', 'clause' => 10, 'keys' => 1] + $this->fields;
        $this->act('submit', 3, compact('fields'))->assertOk();
        Sanctum::actingAs($this->client);
        $this->act('approve', 4, ['fields' => ['claimAmount' => '0']])->assertUnprocessable();
        $this->photo(4)->assertOk();
        $this->act('reject', 5, ['reason' => 'Check'])->assertOk();
        Sanctum::actingAs($this->owner);
        $this->act('submit', 6, compact('fields'))->assertOk();
        Sanctum::actingAs($this->client);
        $this->act('approve', 7, ['fields' => ['objection' => true]])->assertOk();
        $this->sign();
        $old = $this->getJson("$this->path/versions/1/pdf")->assertOk()->getContent();
        $this->assertStringContainsString('/Image', $old);
        Sanctum::actingAs($this->owner);
        $session = $this->begin($this->path, 'review');
        $this->act('revise', 8, ['reason' => 'Correct'])->assertJsonPath('version', 2);
        $this->act('remove', 9, ['id' => 1])->assertOk();
        $this->act('submit', 10, compact('fields'))->assertOk();
        Sanctum::actingAs($this->client);
        $this->act('approve', 11, ['fields' => ['notes' => 'Disagree', 'objection' => true]])->assertOk();
        $this->getJson("$this->path/paraksti")->assertJsonPath('count', 0);
        $this->sign();
        Sanctum::actingAs($this->owner);
        $this->postJson($session, ['action' => 'confirm'])->assertNotFound();
        $this->sign();
        $this->assertSame($old, $this->getJson("$this->path/versions/1/pdf")->assertOk()->getContent());
        $this->assertSame(0, DrosibasNauda::sole()->retained_cents);
        $snapshot = AtdosanasAkts::sole()->versijas()->where('versija', 2)->sole()->snapshot();
        $this->assertSame(['delta' => ['km' => 80, 'fuel' => -75], 'missing' => ['keys' => 1],
            'extras' => ['Bērnu sēdeklis']], $snapshot['comparison']);
        $this->assertTrue($snapshot['inspection']['client']['objection']);
        $this->assertTrue($booking->fresh()->returned_at->lt($booking->beigu_laiks));
        Sanctum::actingAs(Persona::forceCreate(['loma' => 'administrators', 'epasts' => 'admin@example.test', 'email_verified_at' => now()]));
        foreach (['', '/foto/2', '/paraksti', '/paraksti/pdf', '/versions/1/pdf'] as $path) {
            $this->getJson($this->path.$path)->assertNotFound();
        }
        Sanctum::actingAs($this->client);
        DB::table('nodosanas_foto')->update(['sha256' => str_repeat('0', 64)]);
        $this->getJson("$this->path/paraksti/pdf")->assertConflict();
    }
}
