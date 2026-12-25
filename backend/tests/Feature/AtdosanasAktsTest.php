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
use Tests\Fixtures\VehicleImages;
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
        $this->travelTo($first->beigu_laiks->copy()->addMinutes(91));
        $vehicle = '/api/transport/'.$this->vehicle->getKey();
        $range = '?from=2026-12-19&until=2026-12-24';
        $this->getJson("$vehicle/calendar$range")->assertJsonPath('events.1.conflict', true);
        $this->getJson('/api/rezervacijas')->assertOk()->assertJsonPath('0.return_conflict', true);
        $this->getJson("$vehicle/availability$range")->assertJsonPath('days.2026-12-23.status', 'busy');
        $periods = $this->getJson($vehicle)->assertOk()->json('rezervacijas');
        $this->assertCount(2, $periods);
        $this->assertContains(null, array_column($periods, 'beigu_laiks'));
        Sanctum::actingAs($this->client);
        $this->postJson('/api/rezervacijas/quote', [
            'transportlidzeklis_id' => $this->vehicle->getKey(),
            'sakuma_laiks' => now()->addDays(3)->toISOString(),
            'beigu_laiks' => now()->addDays(4)->toISOString(),
        ])->assertConflict();
        Sanctum::actingAs($this->owner);
        $this->getJson("$next/nodosana")->assertJsonPath('available', false);
        $this->artisan('rentals:notify')->assertSuccessful();
        $this->artisan('rentals:notify')->assertSuccessful();
        $this->assertSame(2, DB::table('rental_notices')->where('event', 'overdue')->count());
        $this->assertSame(2, DB::table('rental_notices')->where('event', 'conflict')->whereNotNull('processed_at')->count());
        $this->getJson('/api/rezervacijas')->assertJsonPath('0.rental_notice.event', 'conflict')->assertJsonMissingPath('0.rental_notice.reference');
        $this->postJson("$next/claim/no_show", ['revision' => 0, 'reason' => 'Late'])->assertConflict();
        $draft = ['action' => 'save', 'revision' => 0, 'fields' => []];
        $this->postJson("$next/nodosana", $draft)->assertConflict();
        $this->act('receive', 0)->assertOk();
        $this->getJson("$vehicle/availability$range")->assertJsonPath('days.2026-12-23.status', 'free');
        $this->getJson('/api/rezervacijas')->assertJsonPath('0.return_conflict', false)
            ->assertJsonPath('0.reservation_status', 'confirmed');
        $this->postJson("$next/nodosana", $draft)->assertOk();
    }

    public function test_future_booking_during_possession_and_early_receipt_free_the_correct_intervals(): void
    {
        $first = $this->startRental();
        $vehicle = '/api/transport/'.$this->vehicle->getKey();
        $range = '?from=2026-12-17&until=2026-12-24';
        $this->getJson("$vehicle/calendar$range")->assertJsonPath('events.0.end', $first->beigu_laiks->getTimestampMs());
        $this->getJson("$vehicle/availability$range")->assertJsonPath('days.2026-12-21.status', 'free');
        $this->getJson($vehicle)->assertJsonPath('rezervacijas.0.beigu_laiks', $first->beigu_laiks->toISOString());
        Sanctum::actingAs($this->client);
        $payload = $this->quoted([
            'transportlidzeklis_id' => $this->vehicle->getKey(),
            'sakuma_laiks' => $first->beigu_laiks->toISOString(),
            'beigu_laiks' => $first->beigu_laiks->copy()->addDay()->toISOString(),
        ]);
        $id = $this->postJson('/api/rezervacijas', $payload)->assertCreated()->json('rezervacija_id');
        $this->postJson("/api/rezervacijas/$id/payment-intent")->assertOk();
        Sanctum::actingAs($this->owner);
        $this->act('receive', 0)->assertOk();
        $this->getJson("$vehicle/availability$range")->assertJsonPath('days.2026-12-17.status', 'free');
        $this->assertNull($first->fresh()->return_signed_at);
    }

    private function prepareClaim(bool $photos = false): string
    {
        $this->startRental($photos);
        $this->travel(2)->hours();
        $this->act('receive', 0)->assertOk();
        if ($photos) {
            $this->photo(1)->assertOk();
        }
        $fields = ['claimAmount' => '8.20', 'claimReason' => 'Fuel', 'clause' => 10] + $this->fields;
        $this->act('submit', 1 + (int) $photos, compact('fields'))->assertOk();
        Sanctum::actingAs($this->client);
        $this->act('approve', 2 + (int) $photos, ['fields' => ['objection' => true]])->assertOk();
        $this->sign();
        Sanctum::actingAs($this->owner);
        $this->sign();
        $this->assertDatabaseCount('pretenzija', 0);
        $path = "$this->base/claim";
        $this->getJson($path)->assertOk()->assertJsonPath('comparison.inspection.owner.claimAmount', '8.20');

        return $path;
    }

    private function claim(string $amount = '8.20', bool $photos = false): string
    {
        $path = $this->prepareClaim($photos);
        $data = ['revision' => 0, 'reason' => 'Fuel', 'clause' => 10, 'categories' => ['energy']];
        $this->postJson("$path/request", $data + ['amount' => '9.00'])->assertUnprocessable();
        $this->postJson("$path/request", $data + ['amount' => $amount, 'adjustment' => 'Receipt'])->assertOk()
            ->assertJsonPath('claim.statuss', 'waiting')->assertJsonPath('comparison.inspection.client.objection', true);
        $this->postJson("$this->base/deposit/refund")->assertConflict();
        Sanctum::actingAs($this->client);
        $this->postJson("$this->base/deposit/accept")->assertConflict();

        return $path;
    }

    public function test_partial_agreement_requires_reasoned_review_and_protects_evidence(): void
    {
        $photos = extension_loaded('gd');
        $path = $this->claim(photos: $photos);
        $reply = ['revision' => 1, 'amount' => '5', 'reason' => 'Disagree', 'evidence' => [VehicleImages::file()]];
        $this->postJson("$path/partial", ['amount' => '8.20'] + $reply)->assertUnprocessable();
        $file = $this->postJson("$path/partial", $reply)->assertOk()->assertJsonPath('claim.proposed_cents', 500)
            ->json('claim.history.1.evidence.0.id');
        $this->assertEmpty($this->transport->refunds);
        $this->postJson("$path/accept", ['revision' => 2])->assertConflict();
        $evidence = "$path/evidence/$file";
        $this->getJson($evidence)->assertOk();
        $this->deleteJson($evidence)->assertStatus(405);
        $other = Persona::forceCreate(['loma' => 'klients', 'epasts' => 'other@example.test', 'email_verified_at' => now()]);
        $other->klients()->create([]);
        Sanctum::actingAs($other);
        $this->getJson($evidence)->assertForbidden();
        $this->getJson($path)->assertForbidden();
        $this->getJson("$this->path/paraksti/pdf")->assertNotFound();
        $this->getJson("$this->path/foto/1")->assertNotFound();
        $admin = '/api/admin/claims/'.Rezervacija::sole()->getKey();
        $this->postJson("$admin/review", ['revision' => 2])->assertForbidden();
        Sanctum::actingAs(Persona::forceCreate(['loma' => 'administrators', 'epasts' => 'admin@example.test', 'email_verified_at' => now()]));
        $details = '/api/admin/bookings/'.Rezervacija::sole()->getKey();
        $this->getJson($details)->assertOk()->assertJsonPath('return.downloadable', true)
            ->assertJsonPath('handover.downloadable', true)->assertJsonMissingPath('return.apskate');
        $this->getJson("$details/history")->assertOk()->assertJsonCount(15, 'data')
            ->assertJsonMissingPath('data.0.details');
        $this->getJson("$details/history?page=2")->assertOk()->assertJsonPath('current_page', 2);
        $this->getJson('/api/admin/claims?status=partial')->assertOk()->assertJsonPath('total', 1);
        $this->getJson($path)->assertOk()->assertJsonPath('signed', true)
            ->assertJsonPath('comparison.differences.delta.fuel', -75)->assertJsonMissingPath('claim.history.1.evidence.0.content');
        $this->getJson("$this->base/ligums/paraksti/pdf")->assertOk();
        $this->getJson($evidence)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->getJson("$this->path/paraksti/pdf")->assertOk();
        if ($photos) {
            $this->getJson("$this->path/foto/1")->assertOk();
            $this->getJson("$this->base/nodosana/foto/1")->assertOk();
        }
        $this->act('revise', 4, ['reason' => 'Edit'])->assertNotFound();
        $this->postJson("$admin/review", ['revision' => 2])->assertOk()->assertJsonPath('claim.statuss', 'review');
        $data = ['revision' => 3, 'amount' => '6'];
        $this->postJson("$admin/resolve", $data)->assertUnprocessable();
        $this->postJson("$admin/resolve", $data + ['reason' => 'Meter'])->assertOk()
            ->assertJsonPath('claim.statuss', 'completed')->assertJsonPath('claim.awarded_cents', 600)
            ->assertJsonPath('booking.deposit.refunded_cents', 9400);
        $this->postJson("$admin/resolve", $data + ['reason' => 'Meter'])->assertConflict();
        $this->assertCount(1, $this->transport->refunds);
    }

    public function test_client_acceptance_after_supplement_lost_stripe_response_and_stale_tabs(): void
    {
        $path = $this->claim();
        Sanctum::actingAs($this->owner);
        $this->postJson("$path/supplement", ['revision' => 1, 'reason' => 'Invoice', 'evidence' => [VehicleImages::file()]])->assertOk();
        Sanctum::actingAs($this->client);
        $this->postJson("$path/accept", ['revision' => 1])->assertConflict();
        Rezervacija::sole()->maksajumi()->update(['sync_until' => now()->addMinute()]);
        $this->postJson("$path/accept", ['revision' => 2])->assertConflict();
        $this->travel(2)->minutes();
        $this->transport->loseRefundResponse = true;
        $this->postJson("$path/accept", ['revision' => 2])->assertOk()->assertJsonPath('claim.statuss', 'settling');
        $this->postJson("$path/accept", ['revision' => 2])->assertConflict();
        $this->travel(2)->minutes();
        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->getJson($path)->assertJsonPath('claim.statuss', 'completed')->assertJsonPath('booking.deposit.refunded_cents', 9180);
        $this->assertCount(1, $this->transport->refunds);
    }

    public function test_no_deposit_dispute_and_rejection_without_charge(): void
    {
        $this->vehicle->update(['deposit_cents' => 0, 'deposit_terms' => null]);
        $path = $this->claim();
        $this->postJson("$path/dispute", ['revision' => 1, 'reason' => 'Pre-existing damage'])->assertOk();
        $admin = '/api/admin/claims/'.Rezervacija::sole()->getKey();
        Sanctum::actingAs(Persona::forceCreate(['loma' => 'administrators', 'epasts' => 'admin@example.test', 'email_verified_at' => now()]));
        $this->postJson("$admin/review", ['revision' => 2])->assertOk();
        $this->postJson("$admin/resolve", ['revision' => 3, 'amount' => '0', 'reason' => 'Old damage'])
            ->assertOk()->assertJsonPath('claim.statuss', 'completed')->assertJsonPath('claim.awarded_cents', 0);
        $this->assertDatabaseCount('drosibas_nauda', 0);
        $this->assertEmpty($this->transport->refunds);
    }

    public function test_excess_is_recorded_without_an_extra_charge(): void
    {
        $path = $this->claim('130');
        $this->postJson("$path/accept", ['revision' => 1])->assertOk()->assertJsonPath('claim.balance_cents', 3000)
            ->assertJsonPath('booking.deposit.retained_cents', 10000)->assertJsonPath('claim.statuss', 'completed');
        $this->assertEmpty($this->transport->refunds);
        $this->assertDatabaseCount('maksajums', 1);
    }

    public function test_mixed_claim_limits_damage_and_credits_the_deposit_once(): void
    {
        $this->vehicle->update(['deductible_cents' => 12000]);
        $path = $this->prepareClaim();
        $this->vehicle->update(['deductible_cents' => 99999]);
        $base = ['revision' => 0, 'reason' => 'Damage', 'clause' => 12, 'adjustment' => 'Invoice'];
        $this->postJson("$path/request", $base + ['amount' => '120.01', 'categories' => ['damage']])->assertUnprocessable();
        $mixed = $base + ['amount' => '130', 'categories' => ['damage', 'energy']];
        $this->postJson("$path/request", $mixed)->assertUnprocessable();
        $this->postJson("$path/request", $mixed + ['damage_amount' => '120.01'])->assertUnprocessable();
        $this->postJson("$path/request", $mixed + ['damage_amount' => '120'])->assertOk();
        Sanctum::actingAs($this->client);
        $this->postJson("$path/accept", ['revision' => 1])->assertOk()
            ->assertJsonPath('claim.history.0.details.damage_cents', 12000)
            ->assertJsonPath('booking.deposit.retained_cents', 10000)
            ->assertJsonPath('claim.balance_cents', 3000);
    }

    public function test_zero_deductible_allows_energy_claim_only(): void
    {
        $this->vehicle->update(['deductible_cents' => 0]);
        $path = $this->prepareClaim();
        $base = ['revision' => 0, 'reason' => 'Invoice', 'amount' => '8.20'];
        $this->postJson("$path/request", $base + ['clause' => 12, 'categories' => ['damage']])->assertUnprocessable();
        $this->postJson("$path/request", $base + ['clause' => 10, 'categories' => ['energy']])->assertOk();
    }

    public function test_acceptance_without_deposit_records_the_entire_balance(): void
    {
        $this->vehicle->update(['deposit_cents' => 0, 'deposit_terms' => null]);
        $path = $this->claim();
        $this->postJson("$path/accept", ['revision' => 1])->assertOk()
            ->assertJsonPath('claim.statuss', 'completed')->assertJsonPath('claim.balance_cents', 820);
        $this->assertDatabaseCount('drosibas_nauda', 0);
        $this->assertEmpty($this->transport->refunds);
    }

    public function test_signed_source_is_rechecked_before_final_decision(): void
    {
        $path = $this->claim();
        DB::table('atdosanas_versija')->update(['saturs' => 'corrupt']);
        $this->postJson("$path/accept", ['revision' => 1])->assertConflict();
        $this->assertDatabaseHas('pretenzija', ['statuss' => 'waiting', 'revision' => 1]);
        $this->assertEmpty($this->transport->refunds);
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
        $this->getJson('/api/admin/bookings/'.$booking->getKey())->assertOk()
            ->assertJsonPath('handover.downloadable', false)->assertJsonPath('return.downloadable', false);
        foreach (['', '/foto/2', '/paraksti', '/paraksti/pdf', '/versions/1/pdf'] as $path) {
            $this->getJson($this->path.$path)->assertNotFound();
        }
        Sanctum::actingAs($this->client);
        DB::table('nodosanas_foto')->update(['sha256' => str_repeat('0', 64)]);
        $this->getJson("$this->path/paraksti/pdf")->assertConflict();
    }
}
