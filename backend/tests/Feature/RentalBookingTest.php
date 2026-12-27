<?php

namespace Tests\Feature;

use App\Models\Persona;
use App\Models\DrosibasNauda;
use Tests\Fixtures\VehicleImages;
use App\Models\Rezervacija;
use App\Models\Transportlidzeklis;
use App\Models\TransportliedzieklsVeids;
use App\Models\Maksajums;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RentalBookingTest extends TestCase
{
    use RefreshDatabase;

    private Persona $client;

    private Persona $owner;

    private Transportlidzeklis $vehicle;

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(now()->setDate(2026, 12, 1)->startOfDay());
        foreach (['klients' => 'client', 'pakalpojumu_sniedzejs' => 'owner'] as $role => $key) {
            $this->$key = Persona::forceCreate(['loma' => $role, 'epasts' => "$key@example.test", 'email_verified_at' => now()]);
        }
        $this->client->klients()->create([]);
        $this->vehicle = $this->owner->pakalpojumuSniedzejs()->create(['iela' => 'Testa', 'majas_numurs' => '1', 'pilseta' => 'Rīga'])
            ->transportlidzekli()->create([
                'veids_id' => TransportliedzieklsVeids::create(['nosaukums' => 'Auto', 'tips' => 'auto'])->getKey(),
                'marka' => 'Test', 'modelis' => 'Model', 'registracijas_numurs' => 'TEST', 'adrese' => 'Rīga',
                'statuss' => 'pieejams', 'dienas_nomas_cena' => '50.00',
            ])->refresh();
        $this->path = '/api/transport/'.$this->vehicle->getKey();
        Sanctum::actingAs($this->client);
    }

    private function period(string $from = '10:00', string $to = '12:00'): array
    {
        return ['transportlidzeklis_id' => $this->vehicle->getKey(),
            'sakuma_laiks' => "2026-12-16T$from:00+02:00", 'beigu_laiks' => "2026-12-16T$to:00+02:00"];
    }

    private function ms(string $date): int
    {
        return \Carbon\CarbonImmutable::parse($date, 'Europe/Riga')->getTimestampMs();
    }

    private function span(string $start, string $end): array
    {
        return ['start' => $this->ms($start), 'end' => $this->ms($end)];
    }

    public function test_identity_only_gates_new_holds_and_preserves_existing_stripe_checkout(): void
    {
        $this->stripe();
        $cancel = $this->postJson('/api/rezervacijas', $this->quoted($this->period()))->assertCreated()->json('rezervacija_id');
        config(['identity.mode' => 'demo']);
        $this->deleteJson("/api/rezervacijas/$cancel")->assertOk()->assertJsonPath('reservation_status', 'cancelled');
        config(['identity.mode' => 'off']);
        $id = $this->postJson('/api/rezervacijas', $this->quoted($this->period()))->assertCreated()->json('rezervacija_id');
        config(['identity.mode' => 'demo']);
        $this->getJson("/api/rezervacijas/$id")->assertOk();
        $this->postJson("/api/rezervacijas/$id/payment-intent")->assertOk()->assertJsonPath('status', 'succeeded');
        $this->get("/api/rezervacijas/$id/invoice")->assertOk();
        $payload = $this->quoted($this->period('14:00', '16:00'));
        $this->postJson('/api/rezervacijas', $payload + ['identity' => 'verified'])->assertForbidden()->assertJsonPath('code', 'identity_required');
        $session = $this->postJson('/api/profile/identity/sessions', ['method' => 'eid'])->assertCreated()->json('session_id');
        $this->postJson("/api/profile/identity/sessions/$session/decision", ['action' => 'confirm'])->assertOk();
        $this->postJson('/api/rezervacijas', $payload)->assertCreated();
    }

    private function paidDeposit(bool $complete = true): string
    {
        $this->vehicle->update(['deposit_cents' => 30000, 'deposit_terms' => 'Return clean']);
        $path = $this->hold();
        $this->postJson("$path/payment-intent")->assertOk()->assertJsonPath('status', 'succeeded');
        // Legacy bookings created before return acts still use the original deposit flow.
        Rezervacija::whereKey(basename($path))->update(['return_required' => false]);
        $this->getJson($path)->assertJsonPath('deposit.statuss', 'paid');
        Sanctum::actingAs($this->owner);
        if ($complete) {
            $this->postJson("$path/deposit/complete")->assertOk()->assertJsonPath('statuss', 'awaiting_return');
        }

        return "$path/deposit";
    }

    public function test_claim_migration_preserves_open_legacy_deductions_and_evidence(): void
    {
        $this->stripe();
        $path = $this->paidDeposit();
        $migration = require database_path('migrations/2026_12_22_000003_create_pretenzija.php');
        // Simulate a pre-notification database, before both migrations.
        $inbox = require database_path('migrations/2026_12_23_000001_extend_rental_notices.php');
        DB::table('rental_notices')->where('event', 'booking_paid')->delete();
        $inbox->down();
        $migration->down();
        $deposit = DrosibasNauda::sole();
        $deposit->requested_cents = 6000;
        $deposit->transition('requested', $this->owner, 6000, 'Fuel');
        $file = $deposit->evidence()->create(['mime_type' => 'image/png', 'content' => base64_encode('original')]);
        $migration->up();
        $inbox->up();
        $this->assertDatabaseHas('pretenzija', ['kind' => 'legacy', 'statuss' => 'waiting', 'amount_cents' => 6000]);
        Sanctum::actingAs($this->client);
        $this->assertSame('original', $this->getJson("$path/evidence/".$file->getKey())->assertOk()->getContent());
        $this->postJson(dirname($path).'/claim/accept', ['revision' => 0])->assertOk()
            ->assertJsonPath('booking.deposit.retained_cents', 6000)->assertJsonPath('claim.statuss', 'completed');
        $this->postJson("$path/accept")->assertConflict();
    }

    public function test_one_test_charge_discount_and_immutable_deposit_quote_and_invoice(): void
    {
        $stripe = $this->stripe(false);
        $period = ['beigu_laiks' => '2026-12-19T10:00:00+02:00'] + $this->period();
        $this->vehicle->discounts()->create(['minimum_hours' => 72, 'unit' => 'day', 'percent' => 10]);
        $this->vehicle->update(['discounts_enabled' => true, 'deposit_cents' => 10000]);
        $old = $this->quoted($period);
        $this->vehicle->update(['deposit_cents' => 30000, 'deposit_terms' => 'Original']);
        $changed = $this->postJson('/api/rezervacijas', $old)->assertConflict()->assertJsonPath('total', '435.00')
            ->assertJsonPath('subtotal', '150.00')->assertJsonPath('discount_amount', '15.00')
            ->assertJsonPath('rental_total', '135.00')->assertJsonPath('deposit_cents', 30000);
        $this->vehicle->update(['deposit_terms' => 'New terms']);
        $this->postJson('/api/rezervacijas', $period + ['quote_token' => $changed->json('quote_token')])->assertConflict();
        $id = $this->postJson('/api/rezervacijas', $this->quoted($period) + ['deposit_cents' => 1, 'total' => '1.00'])
            ->assertCreated()->assertJsonPath('deposit.statuss', 'awaiting_payment')->json('rezervacija_id');
        $this->vehicle->update(['deposit_cents' => 0, 'deposit_terms' => null]);
        $this->assertSame(43500, $stripe->intent['amount']);
        $stripe->authorize('google_pay');
        $this->postJson("/api/rezervacijas/$id/payment-intent")->assertJsonPath('status', 'succeeded');
        $this->assertSame('google_pay', Maksajums::sole()->payment_method);
        $this->getJson("/api/rezervacijas/$id")->assertJsonPath('deposit.amount_cents', 30000)
            ->assertJsonPath('deposit.terms', 'New terms')->assertJsonPath('deposit_status', 'paid');
        $this->get("/api/rezervacijas/$id/invoice")->assertOk()->assertSee('135.00 EUR')->assertSee('300.00 EUR')->assertSee('435.00 EUR');
    }

    public function test_deposit_refund_requires_verified_stripe_success_and_replays_are_harmless(): void
    {
        $stripe = $this->stripe();
        $path = $this->paidDeposit(false);
        $this->postJson("$path/refund")->assertConflict();
        $this->postJson("$path/complete")->assertOk();
        $stripe->loseRefundResponse = true;
        $this->postJson("$path/refund")->assertOk()->assertJsonPath('statuss', 'refunding');
        $this->postJson("$path/refund")->assertConflict();
        $this->assertSame(30000, $stripe->refunds[0]['amount']);
        $this->assertNotEmpty(collect($stripe->requests)->last()[3]);
        $stripe->refunds[0]['status'] = 'pending';
        $this->event($stripe->refunds[0], 'refund.created', forged: true)->assertBadRequest();
        $this->event($stripe->refunds[0], 'refund.created')->assertNoContent();
        $this->assertSame('refunding', DrosibasNauda::sole()->statuss);
        $stripe->refunds[0]['status'] = 'succeeded';
        $this->event($stripe->refunds[0], 'refund.updated', 'evt_update')->assertNoContent();
        $this->event($stripe->refunds[0], 'refund.updated', 'evt_update')->assertNoContent();
        $this->assertSame('refunded', DrosibasNauda::sole()->statuss);
        $this->assertCount(1, $stripe->refunds);
        $this->assertSame(1, DrosibasNauda::sole()->history()->where('event', 'refunded')->count());
    }

    public function test_only_admin_can_retry_a_confirmed_failed_deposit_refund_once(): void
    {
        $stripe = $this->stripe();
        $path = $this->paidDeposit();
        $this->postJson("$path/refund")->assertOk()->assertJsonPath('statuss', 'refunded');
        $stripe->refunds[0]['status'] = 'failed';
        $stripe->intent['latest_charge']['amount_refunded'] = 0;
        $this->event($stripe->refunds[0], 'refund.failed', 'evt_failed')->assertNoContent();
        $deposit = DrosibasNauda::sole();
        $this->assertSame('refund_failed', $deposit->statuss);
        $this->assertSame(0, $deposit->refunded_cents);
        $retry = '/api/admin/deposits/'.$deposit->getKey().'/retry';
        $this->postJson($retry)->assertForbidden();
        Sanctum::actingAs(Persona::forceCreate(['loma' => 'administrators', 'epasts' => 'admin@example.test', 'email_verified_at' => now()]));
        $this->postJson($retry)->assertOk()->assertJsonPath('statuss', 'refunded')->assertJsonPath('refunded_cents', 30000);
        $this->postJson($retry)->assertConflict();
        $this->event($stripe->refunds[0], 'refund.failed', 'evt_delayed')->assertNoContent();
        $this->assertCount(2, $stripe->refunds);
        $this->assertNotSame($stripe->refunds[0]['metadata']['deposit_key'], $stripe->refunds[1]['metadata']['deposit_key']);
        $this->assertDatabaseHas('maksajums', ['refund_status' => 'partial']);
        $this->assertDatabaseHas('stripe_refunds', ['status' => 'failed', 'refunded_at' => null]);
    }

    public function test_deposit_refund_recovers_after_outage_without_a_second_client_decision(): void
    {
        $stripe = $this->stripe();
        $path = $this->paidDeposit();
        $this->postJson("$path/request", ['amount' => '25.01', 'reason' => 'Cleaning', 'evidence' => [VehicleImages::file()]])->assertOk();
        Sanctum::actingAs($this->client);
        $stripe->offline = true;
        $this->postJson("$path/accept")->assertOk()->assertJsonPath('statuss', 'refunding')
            ->assertJsonPath('error_code', 'sync_unavailable')->assertJsonPath('refunded_cents', 0);
        $this->postJson("$path/accept")->assertConflict();
        $stripe->offline = false;
        $this->travel(2)->minutes();
        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->assertCount(1, $stripe->refunds);
        $this->assertSame(27499, $stripe->refunds[0]['amount']);
        $this->assertSame('partially_refunded', DrosibasNauda::sole()->statuss);
        $this->assertNull(DrosibasNauda::sole()->error_code);
    }

    public function test_rejected_deposit_refund_without_a_stripe_id_requires_review(): void
    {
        $stripe = $this->stripe();
        $path = $this->paidDeposit();
        $stripe->rejectRefund = true;
        $this->postJson("$path/refund")->assertOk()->assertJsonPath('statuss', 'refund_failed')
            ->assertJsonPath('error_code', 'manual_review')->assertJsonPath('refunded_cents', 0);
        Sanctum::actingAs(Persona::forceCreate(['loma' => 'administrators', 'epasts' => 'admin@example.test', 'email_verified_at' => now()]));
        $this->postJson('/api/admin/deposits/'.DrosibasNauda::sole()->getKey().'/retry')->assertConflict();
        $this->assertEmpty($stripe->refunds);
    }

    public function test_unidentified_external_partial_refund_blocks_automatic_deposit_refund(): void
    {
        $stripe = $this->stripe();
        $path = $this->paidDeposit();
        $stripe->intent['latest_charge']['amount_refunded'] = 100;
        $this->postJson("$path/refund")->assertOk()->assertJsonPath('statuss', 'refunding');
        $this->assertEmpty($stripe->refunds);
        $stripe->refunds[] = ['id' => 're_external', 'object' => 'refund', 'currency' => 'eur', 'amount' => 100,
            'payment_intent' => $stripe->intent['id'], 'charge' => $stripe->intent['latest_charge']['id'],
            'status' => 'succeeded', 'created' => time()];
        $this->event($stripe->refunds[0], 'refund.created')->assertNoContent();
        $this->assertSame('refund_failed', DrosibasNauda::sole()->statuss);
        $this->assertSame('manual_review', DrosibasNauda::sole()->error_code);
        $this->postJson("$path/refund")->assertConflict();
        $this->assertCount(1, $stripe->refunds);
    }

    public function test_deposit_and_rent_are_compensated_together_on_late_capture(): void
    {
        $stripe = $this->stripe();
        $this->vehicle->update(['deposit_cents' => 30000]);
        $path = $this->hold();
        $this->travel(899)->seconds();
        $stripe->afterCapture = fn () => $this->travel(1)->second();
        $this->postJson("$path/payment-intent");
        $this->event($stripe->intent, 'payment_intent.succeeded')->assertNoContent();
        $this->assertCount(1, $stripe->refunds);
        $this->assertSame(35000, $stripe->refunds[0]['amount']);
        $this->getJson($path)->assertJsonPath('reservation_status', 'expired')
            ->assertJsonPath('deposit.statuss', 'refunded')->assertJsonPath('deposit.refunded_cents', 30000);
    }

    public function test_deposit_evidence_is_private_and_disputes_require_admin_review(): void
    {
        $stripe = $this->stripe();
        $path = $this->paidDeposit();
        $data = ['amount' => '60', 'reason' => 'Cleaning'];
        $this->postJson("$path/request", $data)->assertUnprocessable();
        $data['evidence'] = [VehicleImages::file()];
        $this->postJson("$path/request", ['amount' => 301] + $data)->assertUnprocessable();
        $this->postJson("$path/request", ['reason' => ' '] + $data)->assertUnprocessable();
        $file = $this->postJson("$path/request", $data)->assertOk()->assertJsonPath('statuss', 'requested')
            ->assertJsonMissingPath('evidence.0.content')->json('evidence.0.id');
        $this->postJson("$path/accept")->assertForbidden();
        $this->postJson("$path/refund")->assertConflict();
        $this->assertEmpty($stripe->refunds);
        $adminPath = '/api/admin/deposits/'.DrosibasNauda::sole()->getKey().'/resolve';
        $decision = ['amount' => '50.00', 'reason' => 'Receipt'];
        $other = Persona::forceCreate(['loma' => 'klients', 'epasts' => 'other@example.test', 'email_verified_at' => now()]);
        $other->klients()->create([]);
        Sanctum::actingAs($other);
        $this->getJson("$path/evidence/$file")->assertForbidden();
        $this->postJson("$path/accept")->assertForbidden();
        Sanctum::actingAs($this->client);
        $this->getJson("$path/evidence/$file")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->postJson("$path/dispute", ['reason' => 'Not agreed'])->assertOk()->assertJsonPath('statuss', 'disputed');
        $this->postJson("$path/accept")->assertConflict();
        $this->postJson($adminPath, $decision)->assertForbidden();
        Sanctum::actingAs(Persona::forceCreate(['loma' => 'administrators', 'epasts' => 'admin@example.test', 'email_verified_at' => now()]));
        $this->getJson('/api/admin/deposits?status=disputed')->assertOk()->assertJsonPath('data.0.requested_cents', 6000);
        $this->postJson($adminPath, ['amount' => '61'] + $decision)->assertUnprocessable();
        $this->postJson($adminPath, $decision)->assertOk()->assertJsonPath('statuss', 'partially_refunded')
            ->assertJsonPath('retained_cents', 5000)->assertJsonPath('refunded_cents', 25000);
        $this->postJson($adminPath, $decision)->assertConflict();
        $this->assertCount(1, $stripe->refunds);
        $this->assertSame(25000, $stripe->refunds[0]['amount']);
    }

    public function test_only_client_acceptance_can_finalize_uncontested_full_deposit_deduction(): void
    {
        $stripe = $this->stripe();
        $path = $this->paidDeposit();
        $this->postJson("$path/request", ['amount' => '300', 'reason' => 'Damage', 'evidence' => [VehicleImages::file()]])->assertOk();
        Sanctum::actingAs($this->client);
        $this->postJson("$path/accept")->assertOk()->assertJsonPath('retained_cents', 30000)->assertJsonPath('statuss', 'retained');
        $this->assertEmpty($stripe->refunds);
    }

    public function test_deposit_expiry_and_cancellation_without_charge(): void
    {
        $stripe = $this->stripe(false);
        $this->vehicle->update(['deposit_cents' => 30000]);
        $path = $this->hold();
        $this->deleteJson($path)->assertOk();
        $this->getJson($path)->assertJsonPath('deposit_status', 'not_collected');
        $path = $this->hold();
        $this->travel(15)->minutes();
        $this->getJson($path)->assertJsonPath('deposit_status', 'not_collected');
        $this->assertEmpty($stripe->refunds);
    }

    public function test_discount_validation_is_atomic_and_thresholds_are_unique(): void
    {
        Sanctum::actingAs($this->owner);
        $day = ['minimum' => 1, 'unit' => 'day', 'percent' => 10];
        $this->putJson($this->path, ['discounts' => [$day]])->assertOk();
        $bad = [null, 'bad', [$day, $day], [$day, ['minimum' => 24, 'unit' => 'hour', 'percent' => 5]],
            [['unit' => 'week'] + $day], [$day + ['id' => 99]],
            array_map(fn ($n) => ['minimum' => $n] + $day, range(1, 21))];
        foreach ([-1, 0, '0.5', true, null, '1e2', 1000000] as $value) {
            $bad[] = [['minimum' => $value] + $day];
            $bad[] = [['percent' => $value] + $day];
        }
        $bad[] = [['percent' => 100] + $day];
        foreach ($bad as $rules) {
            $this->putJson($this->path, ['dienas_nomas_cena' => '40.00', 'discounts_enabled' => true,
                'discounts' => $rules])->assertUnprocessable();
        }
        $this->assertSame('50.00', $this->vehicle->refresh()->dienas_nomas_cena);
        $this->assertFalse($this->vehicle->discounts_enabled);
        $this->assertSame(24, $this->vehicle->discounts()->sole()->minimum_hours);
    }

    public function test_preview_reprices_on_period_change_and_rejects_below_minimum(): void
    {
        $this->vehicle->discounts()->create(['minimum_hours' => 2, 'unit' => 'hour', 'percent' => 99]);
        $preview = fn ($end) => $this->getJson($this->path.'/preview?'.http_build_query(
            $this->span('2026-12-16 10:00', "2026-12-16 $end")));
        $preview('12:00')->assertOk()->assertJsonPath('total', '50.00')->assertJsonPath('settings.discounts', []);
        $this->vehicle->update(['discounts_enabled' => true]);
        $preview('11:59')->assertOk()->assertJsonPath('discount_percent', 0);
        $preview('12:00')->assertOk()->assertJsonPath('total', '0.50')->assertJsonPath('discount_amount', '49.50');
        $this->vehicle->update(['dienas_nomas_cena' => '49.00']);
        $preview('12:00')->assertUnprocessable();
        $this->postJson('/api/rezervacijas', $this->period())->assertUnprocessable();
        $this->assertDatabaseEmpty('rezervacija');
    }

    public function test_discount_consent_locked_price_stripe_and_invoice(): void
    {
        $stripe = $this->stripe();
        $period = ['beigu_laiks' => '2026-12-23T10:00:00+02:00'] + $this->period();
        $old = $this->quoted($period);
        $rule = ['minimum' => 7, 'unit' => 'day', 'percent' => 10];
        Sanctum::actingAs($this->owner);
        $this->putJson($this->path, ['discounts_enabled' => true, 'discounts' => [$rule]])->assertOk();
        Sanctum::actingAs($this->client);
        $changed = $this->postJson('/api/rezervacijas', $old)->assertConflict()->assertJsonPath('total', '315.00');
        // A change in the qualifying threshold needs consent even when the price stays the same.
        $this->vehicle->discounts()->update(['minimum_hours' => 6 * 24]);
        $changed = $this->postJson('/api/rezervacijas', $period + ['quote_token' => $changed->json('quote_token')])
            ->assertConflict()->assertJsonPath('total', '315.00')->assertJsonPath('applied_discount.minimum', 6);
        $this->assertDatabaseEmpty('rezervacija');
        $id = $this->postJson('/api/rezervacijas', $period + ['quote_token' => $changed->json('quote_token'),
            'total' => '1.00', 'kopa_summa' => '1.00', 'discount_percent' => 99, 'pricing_snapshot' => []])
            ->assertCreated()->assertJsonPath('kopa_summa', '315.00')->assertJsonPath('pricing_snapshot.subtotal', '350.00')
            ->assertJsonPath('pricing_snapshot.discount_amount', '35.00')->assertJsonPath('pricing_snapshot.applied_discount.minimum', 6)
            ->json('rezervacija_id');
        $this->assertSame(31500, $stripe->intent['amount']);
        Sanctum::actingAs($this->owner);
        $this->putJson($this->path, ['discounts' => [['percent' => 20] + $rule]])->assertOk();
        Sanctum::actingAs($this->client);
        $url = "/api/rezervacijas/$id";
        $this->getJson($url)->assertJsonPath('pricing_snapshot.discount_percent', 10);
        $this->postJson("$url/payment-intent")->assertOk()->assertJsonPath('status', 'succeeded');
        $this->assertSame(31500, $stripe->intent['amount_received']);
        $this->vehicle->discounts()->delete();
        $this->getJson('/api/rezervacijas')->assertJsonPath('0.pricing_snapshot.total', '315.00')
            ->assertJsonPath('0.maksajumi.0.summa', '315.00');
        $this->get("$url/invoice")->assertOk()->assertSeeInOrder(['350.00 EUR', '(10%)', '−35.00 EUR', '315.00 EUR']);
        Sanctum::actingAs($this->owner);
        $this->getJson($this->path.'/calendar?from=2026-12-15&until=2026-12-25')->assertOk()
            ->assertJsonPath('events.0.pricing.discount_amount', '35.00');
    }

    public function test_discounted_capture_is_refunded_at_the_paid_amount(): void
    {
        $this->vehicle->update(['discounts_enabled' => true]);
        $this->vehicle->discounts()->create(['minimum_hours' => 2, 'unit' => 'hour', 'percent' => 15]);
        $stripe = $this->stripe();
        $path = $this->hold();
        $stripe->afterCapture = function () {
            $this->travel(16)->minutes();
        };
        $this->postJson("$path/payment-intent")->assertOk()->assertJsonPath('status', 'released');
        $this->assertSame(4250, $stripe->intent['amount_received']);
        $this->assertSame([4250], array_column($stripe->refunds, 'amount'));
        $this->assertDatabaseHas('stripe_refunds', ['amount_cents' => 4250, 'status' => 'succeeded']);
    }

    public function test_old_pricing_snapshot_without_discounts_still_renders(): void
    {
        $this->stripe();
        $path = $this->hold();
        $booking = Rezervacija::sole();
        $snapshot = $booking->pricing_snapshot;
        unset($snapshot['discount_percent'], $snapshot['subtotal'], $snapshot['discount_amount'], $snapshot['applied_discount'],
            $snapshot['settings']['discounts'], $snapshot['settings']['discounts_enabled']);
        $booking->update(['pricing_snapshot' => $snapshot]);
        $this->postJson("$path/payment-intent")->assertOk();
        $this->get("$path/invoice")->assertOk()->assertSee('50.00 EUR')->assertDontSee(__('rental.discount').' (');
    }

    public function test_calendar_windows_privacy_preview_and_stripe_confirmation(): void
    {
        $this->vehicle->update($this->hourly());
        $range = '?from=2026-12-15&until=2026-12-17';
        $url = $this->path.'/availability'.$range;
        $preview = $this->path.'/preview?'.http_build_query($this->span('2026-12-16 10:00', '2026-12-16 13:00'));
        $this->getJson($url)->assertOk()->assertJsonPath('days.2026-12-16.status', 'free');
        $this->getJson($preview)->assertOk()->assertJsonPath('total', '45.00')->assertJsonMissingPath('quote_token');
        $this->assertDatabaseEmpty('rezervacija');
        $this->stripe();
        foreach ([['10:00', '13:00'], ['17:00', '20:00']] as [$start, $end]) {
            $id = $this->postJson('/api/rezervacijas', $this->quoted($this->period($start, $end)))->assertCreated()->json('rezervacija_id');
            $this->postJson("/api/rezervacijas/$id/payment-intent")->assertOk()->assertJsonPath('status', 'succeeded');
        }
        $this->getJson($preview)->assertConflict();
        $response = $this->getJson($url)->assertOk()->assertJsonPath('days.2026-12-16.status', 'partial');
        $this->assertSame(['days', 'lead_minutes'], array_keys($response->json()));
        $day = $response->json('days.2026-12-16');
        $this->assertSame(['start', 'end', 'status', 'free'], array_keys($day));
        $this->assertSame([
            [$day['start'], $this->ms('2026-12-16 10:00')],
            [$this->ms('2026-12-16 13:00'), $this->ms('2026-12-16 17:00')],
            [$this->ms('2026-12-16 20:00'), $day['end']],
        ], $day['free']);
        $this->getJson($this->path.'/calendar'.$range)->assertForbidden();
        Sanctum::actingAs($this->owner);
        $this->getJson($this->path.'/calendar'.$range)->assertOk()->assertJsonCount(2, 'events')
            ->assertJsonPath('events.0.status', 'confirmed')->assertJsonPath('events.0.test', true)
            ->assertJsonMissingPath('events.0.maksajumi');
        $this->postJson($this->path.'/blocks', $this->span('2026-12-16 11:00', '2026-12-16 14:00'))->assertConflict();
        $this->travel(20)->days();
        $this->getJson($this->path.'/calendar'.$range)->assertJsonPath('events.0.status', 'uncollected');
    }

    public function test_timed_blocks_legacy_dates_ownership_and_month_boundary(): void
    {
        $blocks = $this->path.'/blocks';
        $range = '?from=2026-12-31&until=2027-01-03';
        $url = $this->path.'/availability'.$range;
        $data = $this->span('2026-12-31 22:00', '2027-01-02 04:00') + ['reason' => 'Private repair'];
        $other = Persona::forceCreate(['loma' => 'pakalpojumu_sniedzejs', 'epasts' => 'foreign@example.test', 'email_verified_at' => now()]);
        $other->pakalpojumuSniedzejs()->create(['iela' => 'Testa', 'majas_numurs' => '2', 'pilseta' => 'Rīga']);
        Sanctum::actingAs($other);
        $this->getJson($this->path.'/calendar'.$range)->assertForbidden();
        $this->postJson($blocks, $data)->assertForbidden();
        Sanctum::actingAs($this->owner);
        $id = $this->postJson($blocks, $data)->assertCreated()->json('id');
        $this->getJson($url)->assertOk()->assertJsonPath('days.2026-12-31.status', 'partial')
            ->assertJsonPath('days.2027-01-01.status', 'busy')->assertJsonPath('days.2027-01-02.status', 'partial')
            ->assertDontSee('Private repair');
        $this->getJson($this->path.'/calendar'.$range)->assertJsonPath('events.0.reason', 'Private repair');
        $this->getJson($this->path)->assertDontSee('Private repair');
        $this->putJson("$blocks/$id", $this->span('2026-12-16 10:00', '2026-12-16 13:00'))->assertOk();
        $this->getJson($url)->assertJsonPath('days.2027-01-01.status', 'free');
        Sanctum::actingAs($this->client);
        $this->postJson('/api/rezervacijas/quote', $this->period())->assertConflict();
        $this->quoted($this->period('13:00', '14:00'));
        Sanctum::actingAs($this->owner);
        $this->deleteJson("$blocks/$id")->assertNoContent();
        $this->putJson($this->path, ['blocked_dates' => ['2027-01-01']])->assertOk();
        $this->getJson($url)->assertJsonPath('days.2027-01-01.status', 'busy');
        $this->putJson("$blocks/2027-01-01", $data)->assertOk();
        $this->assertSame([], $this->vehicle->refresh()->blocked_dates);
    }

    public function test_schedule_filters_cancelled_and_expired_holds_even_before_scheduler(): void
    {
        $range = '?from=2026-12-16&until=2026-12-17';
        $url = $this->path.'/availability'.$range;
        $id = $this->postJson('/api/rezervacijas', $this->quoted($this->period()))->assertCreated()->json('rezervacija_id');
        $this->getJson($url)->assertJsonPath('days.2026-12-16.status', 'partial');
        $this->getJson($url.'&timeline=1')->assertOk()
            ->assertJsonPath('server_time', now()->getTimestampMs())
            ->assertJsonPath('days.2026-12-16.temporary', [[$this->ms('2026-12-16 10:00'), $this->ms('2026-12-16 12:00')]])
            ->assertDontSee('expires_at')->assertDontSee('rezervacija_id')->assertDontSee('klients');
        $this->deleteJson("/api/rezervacijas/$id")->assertOk();
        $this->getJson($url.'&timeline=1')->assertJsonPath('days.2026-12-16.temporary', []);
        $this->getJson($url)->assertJsonPath('days.2026-12-16.status', 'free');
        $id = $this->postJson('/api/rezervacijas', $this->quoted($this->period('14:00', '15:00')))->assertCreated()->json('rezervacija_id');
        Maksajums::create(['rezervacija_id' => $id, 'summa' => '50.00', 'statuss' => 'gaida',
            'tranzakcijas_numurs' => 'secret', 'is_test' => true, 'stripe_status' => 'processing']);
        Sanctum::actingAs($this->owner);
        $this->getJson($this->path.'/calendar'.$range)->assertJsonPath('events.0.status', 'cancelled')
            ->assertJsonPath('events.1.status', 'processing')->assertJsonMissingPath('events.1.client')->assertDontSee('secret');
        $this->postJson($this->path.'/blocks', $this->span('2026-12-16 14:00', '2026-12-16 17:00'))->assertConflict();
        $this->travel(15)->minutes();
        $this->getJson($url)->assertJsonPath('days.2026-12-16.status', 'free');
        $this->getJson($this->path.'/calendar'.$range)->assertJsonPath('events.1.status', 'expired');
    }

    public function test_schedule_bounds_lead_time_and_riga_dst(): void
    {
        $url = $this->path.'/availability';
        $this->getJson($url.'?from=2026-12-01&until=2027-05-01')->assertUnprocessable();
        $this->getJson($url.'?from=2026-12-01&until=2026-12-01')->assertUnprocessable();
        $this->getJson($url.'?from=2026-11-30&until=2026-12-02')->assertJsonPath('days.2026-11-30.status', 'past')
            ->assertJsonPath('days.2026-12-01.status', 'partial')->assertJsonPath('days.2026-12-01.free.0.0', now()->addMinutes(15)->getTimestampMs());
        foreach (['2027-03-28' => 23, '2027-10-31' => 25] as $date => $hours) {
            $next = \Carbon\CarbonImmutable::parse($date)->addDay()->toDateString();
            $day = $this->getJson("$url?from=$date&until=$next")->assertOk()->json("days.$date");
            $this->assertSame($hours * 3600000, $day['end'] - $day['start']);
        }
    }

    public function test_guest_sees_actual_cross_year_rental_not_the_billed_window(): void
    {
        $this->vehicle->update(['daily_pricing_type' => 'fixed', 'daily_return_time' => '12:00']);
        $period = [
            'transportlidzeklis_id' => $this->vehicle->getKey(),
            'sakuma_laiks' => '2026-12-31T20:00:00+02:00', 'beigu_laiks' => '2027-01-02T06:00:00+02:00',
        ];
        $id = $this->postJson('/api/rezervacijas', $this->quoted($period))->assertCreated()
            ->assertJsonPath('pricing_snapshot.units', 2)->json('rezervacija_id');
        $this->stripe();
        $this->postJson("/api/rezervacijas/$id/payment-intent")->assertJsonPath('status', 'succeeded');
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $range = '?from=2026-12-31&until=2027-01-03';
        $this->getJson($this->path.'/calendar'.$range)->assertUnauthorized();
        $this->getJson($this->path.'/availability'.$range)->assertOk()
            ->assertJsonPath('days.2026-12-31.free.0.1', $this->ms('2026-12-31 20:00'))
            ->assertJsonPath('days.2027-01-01.free', [])
            ->assertJsonPath('days.2027-01-02.free.0.0', $this->ms('2027-01-02 06:00'));
        $this->getJson($this->path.'/preview?'.http_build_query($this->span('2027-01-02 06:00', '2027-01-02 16:00')))
            ->assertOk()->assertJsonPath('units', 1)->assertJsonMissingPath('quote_token');
        $this->getJson($this->path)->assertJsonMissingPath('rezervacijas.0.rezervacija_id')
            ->assertJsonMissingPath('rezervacijas.0.apmaksas_statuss');
        $this->assertDatabaseCount('rezervacija', 1);
    }

    public function test_current_block_is_reflected_in_catalog_and_invalid_edits_are_atomic(): void
    {
        Sanctum::actingAs($this->owner);
        $url = $this->path.'/blocks';
        $this->postJson($url, $this->span('2026-12-01 03:00', '2026-12-01 02:00'))->assertUnprocessable();
        $block = $this->span('2026-12-01 00:00', '2026-12-01 03:00') + ['reason' => 'Private'];
        $id = $this->postJson($url, $block)->assertCreated()->json('id');
        $this->getJson('/api/transport')->assertOk()->assertDontSee('Private')
            ->assertJsonPath('0.blocked_until', now()->addHour()->toISOString())
            ->assertJsonPath('0.available_now', false);
        $this->putJson($this->path, ['blocked_dates' => ['2026-12-01']])->assertConflict();
        $this->putJson($this->path, ['blocked_dates' => ['2026-12-02']])->assertOk();
        $this->putJson("$url/2026-12-02", $block)->assertConflict();
        $this->assertSame(['2026-12-02'], $this->vehicle->refresh()->blocked_dates);
        $this->putJson("$url/$id", $this->span('2026-12-02 12:00', '2026-12-02 14:00'))->assertConflict();
        $this->assertDatabaseCount('perioda_blokejums', 1);
        $this->deleteJson("$url/2026-12-02")->assertNoContent();
        $this->deleteJson("$url/$id")->assertNoContent();
        $this->getJson($this->path)->assertJsonPath('blocked_until', null)->assertJsonPath('available_now', true);
    }

    public function test_catalog_period_search_and_next_slot_share_calendar_conflicts(): void
    {
        $vehicleId = $this->vehicle->getKey();
        $this->vehicle->update($this->hourly() + ['blocked_dates' => ['2026-12-17']]);
        $hold = $this->hold();
        $this->vehicle->blocks()->create([
            'sakuma_laiks' => now()->setDate(2026, 12, 16)->setTime(10, 0),
            'beigu_laiks' => now()->setDate(2026, 12, 16)->setTime(11, 0),
        ]);
        $period = http_build_query($this->span('2026-12-16 10:00', '2026-12-16 12:00'));
        $this->getJson('/api/transport?view=map&'.$period)->assertOk()->assertJsonCount(0, 'vehicles');
        $this->getJson($this->path.'/next-availability?'.$period)->assertOk()
            ->assertJsonPath('period.start', $this->ms('2026-12-16 13:00'))
            ->assertJsonPath('period.end', $this->ms('2026-12-16 15:00'))
            ->assertJsonPath('period.unit', 'hour');
        $this->deleteJson($hold)->assertOk();
        $this->getJson('/api/transport?view=availability&'.$period)->assertOk()->assertExactJson([$vehicleId]);

        $hold = $this->hold();
        $this->travel(15)->minutes();
        $this->getJson('/api/transport?view=availability&'.$period)->assertOk()->assertExactJson([$vehicleId]);
        $this->assertNull(Rezervacija::findOrFail(basename($hold))->expired_at);

        $overnight = http_build_query($this->span('2026-12-16 23:00', '2026-12-17 01:00'));
        $this->getJson('/api/transport?'.$overnight)->assertOk()->assertExactJson([]);
        $this->getJson($this->path.'/next-availability?'.$overnight)->assertOk()
            ->assertJsonPath('period.start', $this->ms('2026-12-18 00:00'));
        $this->getJson('/api/transport?view=availability&start='.$this->ms('2026-12-16 10:00'))->assertUnprocessable();
    }

    public function test_next_daily_period_uses_the_configured_return_time(): void
    {
        $this->vehicle->update(['daily_pricing_type' => 'fixed', 'daily_return_time' => '11:00']);
        $this->getJson($this->path.'/next-availability')->assertOk()
            ->assertJsonPath('period.start', $this->ms('2026-12-01 02:15'))
            ->assertJsonPath('period.end', $this->ms('2026-12-02 11:00'))
            ->assertJsonPath('period.unit', 'day');
    }

    private function hourly(): array
    {
        return ['hourly_rental_enabled' => true, 'hourly_price' => '15.00', 'max_hourly_duration' => 3];
    }

    public function test_only_confirmation_starts_one_non_renewable_hold_and_only_the_owner_can_act(): void
    {
        $this->vehicle->update($this->hourly());
        $request = $this->quoted($this->period());
        $this->quoted($this->period('12:00', '13:00'));
        $this->assertDatabaseEmpty('rezervacija');
        $this->travel(2)->minutes();
        $deadline = now()->addMinutes(15)->toISOString();
        $id = $this->postJson('/api/rezervacijas', $request + ['expires_at' => now()->addDay()->toISOString()])
            ->assertCreated()->assertJsonPath('reservation_status', 'pending_payment')
            ->assertJsonPath('pricing_snapshot.unit', 'hour')->assertJsonPath('kopa_summa', '30.00')
            ->assertJsonPath('izveides_datums', now()->toISOString())->assertJsonPath('expires_at', $deadline)
            ->assertJsonMissingPath('transportlidzeklis.sniedzejs.persona.epasts')->json('rezervacija_id');
        $path = "/api/rezervacijas/$id";
        $this->travel(3)->minutes();
        $this->postJson('/api/rezervacijas', $request)->assertConflict()->assertJsonPath('pending_id', $id);
        $this->postJson('/api/rezervacijas/quote', $this->period())->assertConflict()->assertJsonPath('pending_id', $id);
        $this->postJson('/api/rezervacijas', $this->quoted($this->period('13:00', '14:00')))
            ->assertConflict()->assertJsonPath('pending_id', $id);
        $this->assertDatabaseCount('rezervacija', 1);
        $this->getJson($path)->assertOk()->assertJsonPath('server_time', now()->toISOString())->assertJsonPath('expires_at', $deadline);
        $this->getJson('/api/rezervacijas')->assertJsonPath('0.expires_at', $deadline);
        $this->assertDatabaseEmpty('maksajums');
        $other = Persona::forceCreate(['loma' => 'klients', 'epasts' => 'other@example.test', 'email_verified_at' => now()]);
        $other->klients()->create([]);
        Sanctum::actingAs($other);
        $this->getJson($path)->assertNotFound();
        $this->deleteJson($path)->assertForbidden();
        $this->postJson("$path/payment-intent")->assertForbidden();
        $this->postJson('/api/rezervacijas/quote', $this->period('09:00', '10:01'))->assertConflict();
        $this->postJson('/api/rezervacijas/quote', $this->period('11:59', '13:00'))->assertConflict();
        $this->postJson('/api/rezervacijas', $this->quoted($this->period('12:00', '13:00')))->assertCreated();
        Sanctum::actingAs($this->owner);
        $this->getJson('/api/rezervacijas')->assertJsonCount(2)->assertJsonPath('0.reservation_status', 'pending_payment');
        $this->putJson($this->path, ['blocked_dates' => ['2026-12-16']])->assertConflict();
    }

    public function test_deadline_releases_period_without_scheduler_and_rejects_late_payment(): void
    {
        $payload = $this->quoted($this->period());
        $id = $this->postJson('/api/rezervacijas', $payload)->assertCreated()->json('rezervacija_id');
        $path = "/api/rezervacijas/$id";
        $this->getJson($this->path)->assertJsonCount(1, 'rezervacijas');
        $this->travel(15)->minutes();
        $this->assertNull(Rezervacija::findOrFail($id)->expired_at);
        $this->getJson($this->path)->assertJsonCount(0, 'rezervacijas');
        $this->getJson('/api/profile/deletion-check')->assertJsonPath('can_delete', true);
        $this->quoted($this->period());
        $this->getJson('/api/rezervacijas')->assertJsonPath('0.reservation_status', 'expired');
        Sanctum::actingAs($this->owner);
        $this->getJson('/api/rezervacijas')->assertJsonCount(0);
        $this->putJson($this->path, ['blocked_dates' => ['2026-12-16']])->assertOk();
        $this->putJson($this->path, ['blocked_dates' => []])->assertOk();
        Sanctum::actingAs($this->client);
        $this->postJson("$path/payment-intent")->assertConflict()->assertJsonPath('reservation_status', 'expired');
        $this->deleteJson($path)->assertConflict();
        $this->getJson($path)->assertOk()->assertJsonPath('expired_at', now()->toISOString());
        $this->assertDatabaseEmpty('maksajums');
        $this->postJson('/api/rezervacijas', $payload)->assertConflict();
        $this->postJson('/api/rezervacijas', $this->quoted($this->period()))->assertCreated();
        $this->assertDatabaseCount('rezervacija', 2);
    }

    public function test_fixed_price_survives_rate_change_and_payment_survives_expiry(): void
    {
        $this->vehicle->update(['daily_pricing_type' => 'fixed', 'daily_return_time' => '09:00']);
        $period = ['beigu_laiks' => '2026-12-17T09:01:00+02:00'] + $this->period();
        $id = $this->postJson('/api/rezervacijas', $this->quoted($period))->assertCreated()
            ->assertJsonPath('pricing_snapshot.units', 2)->assertJsonPath('kopa_summa', '100.00')->json('rezervacija_id');
        $path = "/api/rezervacijas/$id";
        $this->vehicle->update(['dienas_nomas_cena' => '75.00', 'daily_return_time' => '10:00']);
        $this->travel(899)->seconds();
        $this->stripe();
        $this->getJson($path)->assertJsonPath('pricing_snapshot.settings.daily_return_time', '09:00');
        $this->postJson("$path/payment-intent")->assertOk()->assertJsonPath('status', 'succeeded');
        $this->travel(1)->minute();
        $this->artisan('reservations:expire')->assertSuccessful();
        $this->postJson("$path/payment-intent")->assertConflict();
        $this->deleteJson($path)->assertConflict();
        $this->getJson($path)->assertJsonPath('reservation_status', 'confirmed')->assertJsonPath('expired_at', null);
        $this->assertDatabaseCount('maksajums', 1);
        $this->postJson('/api/rezervacijas/quote', $period)->assertConflict();
    }

    public function test_expiration_command_is_idempotent_and_preserves_legacy_paid_history(): void
    {
        config(['rental.hold_minutes' => 7]);
        $legacy = Rezervacija::create(['klients_id' => $this->client->klients->getKey(), 'rezervacijas_datums' => today(),
            'apmaksas_statuss' => 'apmaksata', 'kopa_summa' => '50.00'] + $this->period('06:00', '08:00'));
        $id = $this->postJson('/api/rezervacijas', $this->quoted($this->period()))->assertCreated()
            ->assertJsonPath('expires_at', now()->addMinutes(7)->toISOString())->json('rezervacija_id');
        $this->artisan('reservations:expire')->expectsOutput('Expired reservations: 0')->assertSuccessful();
        $this->travel(8)->minutes();
        $this->artisan('reservations:expire')->expectsOutput('Expired reservations: 1')->assertSuccessful();
        $this->artisan('reservations:expire')->expectsOutput('Expired reservations: 0')->assertSuccessful();
        $this->assertSame('confirmed', $legacy->fresh()->reservation_status);
        $this->assertTrue(Rezervacija::findOrFail($id)->expired_at->equalTo(now()->subMinute()));
        $this->assertDatabaseCount('rezervacija', 2);
    }

    public function test_cancellation_releases_period_but_repeated_abandoned_holds_are_limited(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $id = $this->postJson('/api/rezervacijas', $this->quoted($this->period()))->assertCreated()->json('rezervacija_id');
            $path = "/api/rezervacijas/$id";
            $this->deleteJson($path)->assertOk()->assertJsonPath('reservation_status', 'cancelled');
            $this->getJson($path)->assertJsonPath('cancelled_at', now()->toISOString());
            $this->postJson("$path/payment-intent")->assertConflict();
            $this->deleteJson($path)->assertConflict();
        }
        $this->postJson('/api/rezervacijas', $this->quoted($this->period()))->assertTooManyRequests();
        $this->travel(1)->hour();
        $this->artisan('reservations:expire')->expectsOutput('Expired reservations: 0')->assertSuccessful();
        $this->postJson('/api/rezervacijas', $this->quoted($this->period()))->assertCreated();
        $this->assertDatabaseCount('rezervacija', 4);
    }

    public function test_creation_is_throttled_even_with_invalid_confirmation_tokens(): void
    {
        for ($i = 0; $i < 8; $i++) {
            $this->postJson('/api/rezervacijas', $this->period())->assertConflict();
        }
        $this->postJson('/api/rezervacijas', $this->period())->assertTooManyRequests();
        $this->assertDatabaseEmpty('rezervacija');
    }

    public function test_pickup_must_leave_the_full_payment_window_and_vehicle_is_rechecked_before_payment(): void
    {
        $period = ['sakuma_laiks' => now()->addMinutes(15)->toISOString(), 'beigu_laiks' => now()->addHours(2)->toISOString()]
            + $this->period();
        $quote = $this->quoted($period);
        $this->travel(1)->second();
        $this->postJson('/api/rezervacijas', $quote)->assertUnprocessable();
        $this->assertDatabaseEmpty('rezervacija');
        $id = $this->postJson('/api/rezervacijas', $this->quoted($this->period()))->assertCreated()->json('rezervacija_id');
        $this->stripe();
        $this->vehicle->forceFill(['moderation_hidden_at' => now()])->save();
        $this->postJson("/api/rezervacijas/$id/payment-intent")->assertConflict();
        $this->assertDatabaseEmpty('maksajums');
        $this->getJson("/api/rezervacijas/$id")->assertJsonPath('reservation_status', 'pending_payment');
    }

    public function test_capture_crossing_deadline_is_refunded_once_even_after_lost_response(): void
    {
        $stripe = $this->stripe();
        $path = $this->hold();
        $this->travel(899)->seconds();
        $stripe->afterCapture = function () {
            $this->travel(1)->second();
            throw new \RuntimeException('Lost capture response');
        };
        $this->postJson("$path/payment-intent")->assertStatus(503);
        $this->assertDatabaseHas('maksajums', ['stripe_status' => 'capturing']);
        $this->getJson($path)->assertJsonPath('reservation_status', 'expired');
        $this->quoted($this->period());
        $this->travel(2)->minutes();
        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->event($stripe->intent, 'payment_intent.succeeded')->assertNoContent();
        $this->assertCount(1, $stripe->refunds);
        $this->assertDatabaseHas('stripe_refunds', ['amount_cents' => 5000, 'status' => 'succeeded']);
        $this->assertDatabaseEmpty('rezervaciju_rekinu_arhivs');
        $this->getJson('/api/rezervacijas')->assertJsonPath('0.maksajumi.0.refund_status', 'succeeded')
            ->assertJsonPath('0.maksajumi.0.refunds.0.amount_cents', 5000);
        Mail::assertNothingSent();
    }

    public function test_settings_are_validated_as_a_whole_even_on_partial_update(): void
    {
        Sanctum::actingAs($this->owner);
        foreach ([
            ['dienas_nomas_cena' => 0], ['dienas_nomas_cena' => '51.105'],
            ['hourly_price' => 0], ['hourly_price' => null], ['max_hourly_duration' => 24],
            ['max_hourly_duration' => 0], ['max_hourly_duration' => '1.2'], ['max_hourly_duration' => 4],
            ['daily_pricing_type' => 'fixed'], ['daily_pricing_type' => 'fixed', 'daily_return_time' => '24:00'],
        ] as $invalid) {
            $this->putJson($this->path, $invalid + $this->hourly())->assertUnprocessable();
        }
        $this->assertFalse($this->vehicle->fresh()->hourly_rental_enabled);
        $this->putJson($this->path, ['hourly_rental_enabled' => '1'] + $this->hourly())->assertOk()->assertJsonPath('hourly_price', '15.00');
        $this->putJson($this->path, ['dienas_nomas_cena' => '44.99'])->assertUnprocessable();
        $this->putJson($this->path, ['hourly_rental_enabled' => false])->assertOk()->assertJsonPath('hourly_price', null);
    }

    public function test_invalid_periods_and_riga_date_blocks(): void
    {
        foreach (['10:00', '09:59'] as $end) {
            $this->postJson('/api/rezervacijas/quote', $this->period('10:00', $end))->assertUnprocessable();
        }
        Sanctum::actingAs($this->owner);
        $this->putJson($this->path, ['blocked_dates' => ['2026-12-16']])->assertOk();
        Sanctum::actingAs($this->client);
        $this->postJson('/api/rezervacijas/quote', $this->period())->assertConflict();
        $this->postJson('/api/rezervacijas', $this->period('00:00', '00:01'))->assertConflict();
        $this->postJson('/api/rezervacijas/quote', [
            'sakuma_laiks' => '2026-12-15T21:00:00Z', 'beigu_laiks' => '2026-12-15T22:00:00Z',
        ] + $this->period())->assertOk();
    }

    public function test_quote_consent_overlap_payment_and_snapshot(): void
    {
        $period = $this->period();
        $old = $this->quoted($period);
        $this->vehicle->update($this->hourly());
        $changed = $this->postJson('/api/rezervacijas', $old)->assertConflict()->assertJsonPath('total', '30.00');
        $this->assertDatabaseEmpty('rezervacija');
        $id = $this->postJson('/api/rezervacijas', $period + ['quote_token' => $changed->json('quote_token'), 'kopa_summa' => 1])
            ->assertCreated()->assertJsonPath('kopa_summa', '30.00')->json('rezervacija_id');
        $pay = "/api/rezervacijas/$id/payment-intent";

        $this->stripe();
        $this->vehicle->update(['hourly_price' => '10.00']);
        $this->postJson($pay)->assertOk()->assertJsonPath('status', 'succeeded');
        $this->postJson($pay)->assertConflict();
        $this->getJson('/api/rezervacijas/wallet')->assertNotFound();
        $this->vehicle->update(['dienas_nomas_cena' => '60.00']);
        $this->getJson('/api/rezervacijas')->assertJsonPath('0.pricing_snapshot.settings.dienas_nomas_cena', '50.00')
            ->assertJsonPath('0.pricing_snapshot.unit_price', '15.00');
        $this->postJson('/api/rezervacijas/quote', $this->period('11:00', '13:00'))->assertConflict();
        $this->postJson('/api/rezervacijas/quote', $this->period('12:00', '14:00'))->assertOk()->assertJsonPath('adjacent', true);
        $next = $this->postJson('/api/rezervacijas', $this->quoted($this->period('08:00', '10:00')))->assertCreated();
        $this->deleteJson('/api/rezervacijas/'.$next->json('rezervacija_id'))->assertOk();
        $this->quoted($this->period('08:00', '10:00'));
        Sanctum::actingAs($this->owner);
        $this->putJson($this->path, ['blocked_dates' => ['2026-12-16']])->assertConflict();
    }

    public function test_legacy_obligations_are_preserved_and_wallet_actions_are_removed(): void
    {
        $clientId = $this->client->klients->getKey();
        DB::table('klients')->where('klients_id', $clientId)->update(['balance_cents' => 5000]);
        $this->artisan('payments:legacy-report')->expectsOutput('Balances or discrepancies: 1')->assertSuccessful();
        $this->getJson('/api/profile/deletion-check')->assertJsonPath('can_delete', false)
            ->assertJsonPath('reason', 'pending_payments');
        $this->postJson('/api/rezervacijas', $this->period())->assertConflict();
        $this->postJson('/api/rezervacijas', $this->period('11:00', '12:00') + $this->quoted($this->period()))->assertConflict();
        $this->assertDatabaseEmpty('rezervacija');
        $this->getJson('/api/rezervacijas/wallet')->assertNotFound();
        $this->postJson('/api/rezervacijas/1/pay')->assertNotFound();
        $this->assertArrayNotHasKey('wallet:credit', \Illuminate\Support\Facades\Artisan::all());
        $this->stripe();
        $this->postJson($this->hold().'/payment-intent')->assertOk();
        $this->assertSame(5000, $this->client->klients->fresh()->balance_cents);
        $this->assertDatabaseEmpty('wallet_entries');
    }

    public function test_legacy_report_shows_surviving_data_even_if_the_schema_is_incomplete(): void
    {
        $clientId = $this->client->klients->getKey();
        DB::table('klients')->where('klients_id', $clientId)->update(['balance_cents' => 1200]);
        DB::table('wallet_entries')->insert(['klients_id' => $clientId, 'amount_cents' => 1200, 'reference' => 'legacy']);
        Schema::shouldReceive('hasTable')->with('wallet_entries')->twice()->andReturn(false, true);
        Schema::shouldReceive('hasColumn')->with('klients', 'balance_cents')->twice()->andReturn(true, false);
        Schema::shouldReceive('hasColumn')->with('maksajums', 'is_test')->twice()->andReturn(true);
        $this->artisan('payments:legacy-report')->expectsOutput('Balances without ledger: 1')->assertSuccessful();
        $this->artisan('payments:legacy-report')->expectsOutput('Ledger totals without balances: 1')->assertSuccessful();
        $this->assertSame(1200, $this->client->klients->fresh()->balance_cents);
        $this->assertDatabaseCount('wallet_entries', 1);
    }

    public function test_failed_invoice_archive_leaves_recoverable_capture(): void
    {
        $this->stripe();
        $path = $this->hold();
        $encrypter = Crypt::getFacadeRoot();
        Crypt::shouldReceive('encryptString')->once()->andThrow(new \RuntimeException('Test'));
        $this->postJson("$path/payment-intent")->assertStatus(503);
        $this->assertSame('neapmaksata', Rezervacija::sole()->apmaksas_statuss);
        $this->assertDatabaseHas('maksajums', ['stripe_status' => 'capturing']);
        Mail::assertNothingSent();
        Crypt::swap($encrypter);
        $this->travel(1)->minute();
        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->getJson($path)->assertJsonPath('reservation_status', 'confirmed');
    }

    public function test_old_booking_without_snapshot_remains_payable_at_its_original_price(): void
    {
        $this->assertSame('24h', $this->vehicle->daily_pricing_type);
        $clientId = $this->client->klients->getKey();
        $booking = Rezervacija::create(['klients_id' => $clientId, 'rezervacijas_datums' => today(),
            'apmaksas_statuss' => 'neapmaksata', 'kopa_summa' => '42.33'] + $this->period());
        $this->stripe();
        $this->postJson('/api/rezervacijas/'.$booking->getKey().'/payment-intent')->assertOk()
            ->assertJsonPath('status', 'succeeded');
        $this->assertDatabaseHas('maksajums', ['summa' => '42.33']);
        $this->assertNull($booking->fresh()->pricing_snapshot);
    }

    private function hold(): string
    {
        return '/api/rezervacijas/'.$this->postJson('/api/rezervacijas', $this->quoted($this->period()))
            ->assertCreated()->assertJsonMissingPath('wallet_balance')->json('rezervacija_id');
    }

    private function event(array $intent, string $type, string $id = 'evt_test', bool $live = false, bool $forged = false)
    {
        if (is_array($intent['latest_charge'] ?? null)) {
            $intent['latest_charge'] = $intent['latest_charge']['id'];
        }
        $body = json_encode(['id' => $id, 'object' => 'event', 'type' => $type,
            'livemode' => $live, 'data' => ['object' => $intent]], JSON_THROW_ON_ERROR);
        $time = time();
        $mac = hash_hmac('sha256', "$time.$body", $forged ? 'invalid' : config('services.stripe.webhook_secret'));

        return $this->call('POST', '/api/stripe/webhook', server: [
            'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t=$time,v1=$mac",
        ], content: $body);
    }

    public function test_authorization_and_signed_events_use_the_current_intent_only_once(): void
    {
        $stripe = $this->stripe(false);
        $path = $this->hold();
        $this->assertSame($stripe->intent['id'], Maksajums::sole()->stripe_intent_id);
        $url = "$path/payment-intent";
        $secret = $this->postJson($url, ['amount' => 1, 'currency' => 'usd', 'status' => 'succeeded'])
            ->assertOk()->assertJsonPath('status', 'requires_payment_method')->json('client_secret');
        $this->assertSame(5000, $stripe->intent['amount']);
        $this->assertSame('eur', $stripe->intent['currency']);
        $this->assertSame(['card'], $stripe->intent['allowed_payment_method_types']);
        $this->assertNotEmpty($stripe->requests[0][3]);
        $this->assertStringNotContainsString($secret, json_encode(Maksajums::sole()->getAttributes()));
        $stripe->intent['last_payment_error'] = ['code' => 'card_declined'];
        $this->postJson($url)->assertJsonPath('failed', true)->assertJsonPath('client_secret', $secret);
        $stale = $stripe->intent;
        $stripe->intent['status'] = 'requires_action';
        $this->postJson($url)->assertJsonPath('status', 'requires_action')->assertJsonPath('client_secret', $secret);
        $stripe->authorize('google_pay');
        $type = 'payment_intent.amount_capturable_updated';
        $this->event($stripe->intent, $type, forged: true)->assertBadRequest();
        $this->event($stripe->intent, $type, live: true)->assertBadRequest();
        foreach ([['livemode' => true], ['amount' => 1], ['currency' => 'usd'], ['metadata' => ['rezervacija_id' => '999']]] as $bad) {
            $this->event($bad + $stripe->intent, $type)->assertBadRequest();
        }
        $this->getJson($path)->assertJsonPath('reservation_status', 'pending_payment');
        $stripe->offline = true;
        $this->event($stripe->intent, $type)->assertStatus(503);
        $this->assertDatabaseEmpty('stripe_events');
        $stripe->offline = false;
        $this->event($stripe->intent, $type)->assertNoContent();
        $this->event($stripe->intent, $type)->assertNoContent();
        $this->event($stale, 'payment_intent.payment_failed', 'evt_stale')->assertNoContent();
        $this->assertDatabaseCount('stripe_events', 2);
        $this->assertDatabaseCount('maksajums', 1);
        $this->assertDatabaseCount('rezervaciju_rekinu_arhivs', 1);
        $this->assertCount(1, array_filter($stripe->requests, fn ($r) => str_ends_with($r[1], '/capture')));
        $this->postJson($url)->assertConflict();
        $this->getJson('/api/rezervacijas')->assertJsonPath('0.maksajumi.0.payment_method', 'google_pay')
            ->assertJsonPath('0.reservation_status', 'confirmed')->assertJsonMissingPath('0.maksajumi.0.stripe_intent_id');
        Sanctum::actingAs($this->owner);
        $this->getJson('/api/rezervacijas')->assertJsonPath('0.maksajumi.0.is_test', true)
            ->assertJsonMissingPath('0.maksajumi.0.payment_method');
    }

    public function test_unrecognized_stripe_refund_status_is_not_recorded(): void
    {
        $stripe = $this->stripe();
        $path = $this->hold();
        $this->postJson("$path/payment-intent")->assertOk();
        $charge = $stripe->intent['latest_charge'];
        $refund = [
            'id' => 're_fixture', 'object' => 'refund', 'currency' => 'eur', 'amount' => 100,
            'payment_intent' => $stripe->intent['id'], 'charge' => $charge['id'],
            'status' => 'unrecognized', 'created' => time(),
        ];
        $stripe->refunds = [$refund];

        $this->event($refund, 'refund.updated')->assertBadRequest();
        $this->assertSame(0, Maksajums::sole()->refunds()->count());
        $this->assertNull(Maksajums::sole()->refund_status);
        $this->getJson($path)->assertJsonPath('reservation_status', 'confirmed');
    }

    public function test_expired_authorization_cannot_take_a_rebooked_vehicle(): void
    {
        $stripe = $this->stripe(false);
        $path = $this->hold();
        $this->postJson("$path/payment-intent")->assertOk();
        $stripe->authorize();
        $this->travel(15)->minutes();
        $expiredIntent = $stripe->intent;
        $next = $this->hold();
        $stripe->intent = $expiredIntent;
        $this->event($stripe->intent, 'payment_intent.amount_capturable_updated')->assertNoContent();
        $this->assertSame('canceled', $stripe->intent['status']);
        $this->getJson($next)->assertJsonPath('reservation_status', 'pending_payment');
        $this->getJson($path)->assertJsonPath('reservation_status', 'expired');
        $this->assertDatabaseEmpty('stripe_refunds');
    }

    public function test_cancelled_intent_and_concurrent_retries(): void
    {
        $stripe = $this->stripe(false);
        $path = $this->hold();
        $this->postJson("$path/payment-intent")->assertOk();
        Maksajums::query()->update(['sync_until' => now()->addSeconds(5)]);
        $this->postJson("$path/payment-intent")->assertStatus(202)->assertJsonPath('status', 'processing');
        $this->assertDatabaseCount('maksajums', 1);
        $this->travel(6)->seconds();
        $this->deleteJson($path)->assertOk();
        $this->assertSame('canceled', $stripe->intent['status']);
        $this->getJson($path)->assertJsonPath('reservation_status', 'cancelled');
    }

    public function test_creation_failure_reuses_stable_key_and_checks_remote_amount_and_mode(): void
    {
        $stripe = $this->stripe(false);
        $stripe->offline = true;
        $path = $this->hold();
        $stripe->offline = false;
        $this->postJson("$path/payment-intent")->assertOk();
        $this->assertSame($stripe->requests[0][3], $stripe->requests[1][3]);
        $stripe->authorize();
        $intent = $stripe->intent;
        foreach ([['amount' => 1], ['livemode' => true], ['currency' => 'gbp'], ['capture_method' => 'automatic']] as $invalid) {
            $stripe->intent = $invalid + $intent;
            $this->postJson("$path/payment-intent")->assertStatus(503)->assertJsonMissingPath('client_secret');
        }
        $this->getJson($path)->assertJsonPath('reservation_status', 'pending_payment');
        $this->assertDatabaseEmpty('rezervaciju_rekinu_arhivs');
        Mail::assertNothingSent();
    }

    public function test_external_partial_refund_and_later_webhooks_do_not_issue_a_second_refund(): void
    {
        $stripe = $this->stripe();
        $path = $this->hold();
        $this->postJson("$path/payment-intent")->assertJsonPath('status', 'succeeded');
        $payment = Maksajums::sole();
        $refund = [
            'id' => 're_external', 'object' => 'refund', 'status' => 'pending', 'created' => time(),
            'currency' => 'eur', 'amount' => 1250, 'payment_intent' => $payment->stripe_intent_id,
            'charge' => $payment->stripe_charge_id,
        ];
        $stripe->refunds[] = $refund;
        $this->event($refund, 'refund.created')->assertNoContent();
        $this->assertSame('pending', $payment->fresh()->refund_status);
        $stripe->refunds[0]['status'] = 'succeeded';
        $stripe->intent['latest_charge']['amount_refunded'] = 1250;
        $this->event($refund, 'refund.updated', 'evt_update')->assertNoContent();
        $this->assertSame('partial', $payment->fresh()->refund_status);
        $this->assertCount(1, $stripe->refunds);
        $this->assertDatabaseCount('stripe_refunds', 1);
        $this->getJson($path)->assertJsonPath('reservation_status', 'confirmed');
        $this->deleteJson($path)->assertConflict();
    }

    public function test_expired_capture_refunds_only_the_remainder_and_recovers_a_lost_refund_response(): void
    {
        $stripe = $this->stripe();
        $path = $this->hold();
        $stripe->afterCapture = function () use ($stripe) {
            $this->travel(15)->minutes();
            $stripe->refunds[] = [
                'id' => 're_partial', 'object' => 'refund', 'status' => 'succeeded', 'created' => time(),
                'currency' => 'eur', 'amount' => 1250, 'payment_intent' => $stripe->intent['id'],
                'charge' => $stripe->intent['latest_charge']['id'],
            ];
            $stripe->intent['latest_charge']['amount_refunded'] = 1250;
        };
        $stripe->loseRefundResponse = true;
        $this->postJson("$path/payment-intent")->assertStatus(503);
        $this->assertSame('pending', Maksajums::sole()->refund_status);
        $this->assertSame([1250, 3750], array_column($stripe->refunds, 'amount'));
        $this->assertDatabaseCount('stripe_refunds', 1);

        $this->travel(2)->minutes();
        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->event($stripe->refunds[1], 'refund.created')->assertNoContent();
        $this->assertCount(1, array_filter($stripe->requests, fn ($r) => $r[0] === 'post' && $r[1] === '/v1/refunds'));
        $this->assertSame('succeeded', Maksajums::sole()->refund_status);
        $this->assertDatabaseCount('stripe_refunds', 2);
        $this->assertEquals(5000, DB::table('stripe_refunds')->sum('amount_cents'));
        $this->getJson($path)->assertJsonPath('reservation_status', 'expired');
        Mail::assertNothingSent();
    }

    public function test_unpaid_intent_is_cancelled_by_scheduler_after_an_outage(): void
    {
        $stripe = $this->stripe(false);
        $path = $this->hold();
        $stripe->offline = true;
        $this->travel(15)->minutes();
        $this->artisan('reservations:expire')->assertSuccessful();
        $this->artisan('payments:reconcile')->assertFailed();
        $this->quoted($this->period());
        $stripe->offline = false;
        $this->travel(1)->minute();
        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->assertSame('canceled', $stripe->intent['status']);
        $this->getJson($path)->assertJsonPath('reservation_status', 'expired');
    }

    public function test_legacy_payment_history_has_no_stripe_actions(): void
    {
        $path = $this->hold();
        $booking = Rezervacija::sole();
        $booking->update(['apmaksas_statuss' => 'apmaksata']);
        $booking->maksajumi()->create(['summa' => '50.00', 'tranzakcijas_numurs' => 'old', 'statuss' => 'apstiprinats']);
        $stripe = $this->stripe(false);
        $this->getJson('/api/rezervacijas')->assertJsonPath('0.maksajumi.0.payment_method', 'legacy')
            ->assertJsonPath('0.maksajumi.0.is_test', null);
        $this->postJson("$path/payment-intent")->assertConflict();
        $this->deleteJson($path)->assertConflict();
        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->assertEmpty($stripe->requests);
    }

    public function test_legacy_deadline_is_not_extended_by_a_new_stripe_attempt(): void
    {
        $stripe = $this->stripe(false);
        $booking = Rezervacija::create(['klients_id' => $this->client->klients->getKey(), 'rezervacijas_datums' => today(),
            'apmaksas_statuss' => 'neapmaksata', 'kopa_summa' => '42.33'] + $this->period());
        $this->postJson('/api/rezervacijas/'.$booking->getKey().'/payment-intent')->assertOk();
        $stripe->offline = true;
        $this->travelTo($booking->sakuma_laiks);
        $this->assertFalse(Rezervacija::blocking()->exists());
        $this->assertSame(1, Rezervacija::expireDue());
        $this->assertSame('expired', $booking->fresh()->reservation_status);
    }

    public function test_configuration_is_sandbox_only(): void
    {
        config(['services.stripe.key' => '']);
        $path = $this->hold();
        $this->postJson("$path/payment-intent")->assertStatus(503);
        $stripe = $this->stripe(false);
        $valid = config('services.stripe');
        foreach (['key' => 'pk_live_invalid', 'secret' => 'sk_live_invalid', 'webhook_secret' => '',
            'test_mode' => false, 'currency' => 'usd'] as $name => $bad) {
            config(['services.stripe' => [$name => $bad] + $valid]);
            $this->postJson("$path/payment-intent")->assertStatus(503);
        }
        $this->assertDatabaseEmpty('maksajums');
        $this->assertEmpty($stripe->requests);
    }
}
