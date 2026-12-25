<?php

namespace Tests\Feature;

use App\Models\Persona;
use App\Models\Rezervacija;
use App\Payments\StripePayments;
use App\Support\RentalAvailability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Fixtures\CreatesHandover;
use Tests\TestCase;

final class NoShowTest extends TestCase
{
    use CreatesHandover, RefreshDatabase;

    private function report(): Rezervacija
    {
        config(['rental.no_show_minutes' => 45, 'rental.no_show_percent' => 50]);
        $booking = $this->prepare();
        config(['rental.no_show_minutes' => 5, 'rental.no_show_percent' => 100]);
        $url = dirname($this->path).'/claim/no_show';
        $data = ['revision' => 0, 'reason' => 'Nobody at pickup'];
        $this->travelTo($booking->sakuma_laiks->copy()->addMinutes(44));
        $this->postJson($url, $data)->assertConflict();
        $this->travel(1)->minute();
        $this->postJson($url, $data)->assertOk()->assertJsonPath('booking.reservation_status', 'no_show_pending')
            ->assertJsonPath('claim.amount_cents', 6750);
        $this->postJson($url, $data)->assertConflict();
        $this->edit('save', 0, [])->assertConflict();
        $this->assertEmpty($this->transport->refunds);
        $this->assertTrue(RentalAvailability::overlapping($this->vehicle->rezervacijas(), now(), now()->addHour())->blocking()->exists());
        Sanctum::actingAs($this->client);

        return $booking->refresh();
    }

    public function test_confirmed_no_show_refunds_unused_rent_and_deposit_once_without_return(): void
    {
        $booking = $this->report();
        $base = dirname($this->path);
        $this->postJson("$base/claim/accept", ['revision' => 1])->assertOk()
            ->assertJsonPath('booking.reservation_status', 'no_show')->assertJsonPath('claim.statuss', 'completed')
            ->assertJsonPath('booking.deposit.refunded_cents', 10000);
        $this->assertFalse(RentalAvailability::overlapping($this->vehicle->rezervacijas(), now(), now()->addHour())->blocking()->exists());
        $this->postJson("$base/payment-intent")->assertConflict();
        $this->deleteJson($base)->assertConflict();
        $this->assertDatabaseCount('atdosanas_akts', 0);
        app(StripePayments::class)->sync($booking->maksajumi()->first(), readRefunds: true);
        $this->assertCount(1, $this->transport->refunds);
        $this->assertSame(16750, $this->transport->refunds[0]['amount']);
        Sanctum::actingAs($this->owner);
        $this->getJson('/api/rezervacijas')->assertOk()->assertJsonPath('0.reservation_status', 'no_show');
    }

    public function test_no_show_dispute_without_deposit_refunds_rent_on_rejection(): void
    {
        $this->vehicle->update(['deposit_cents' => 0, 'deposit_terms' => null]);
        $booking = $this->report();
        $base = dirname($this->path);
        $this->postJson("$base/claim/dispute", ['revision' => 1, 'reason' => 'Owner absent'])->assertOk();
        $this->assertEmpty($this->transport->refunds);
        Sanctum::actingAs(Persona::forceCreate(['loma' => 'administrators', 'epasts' => 'admin@example.test', 'email_verified_at' => now()]));
        $admin = '/api/admin/claims/'.$booking->getKey();
        $this->postJson("$admin/review", ['revision' => 2])->assertOk();
        $this->postJson("$admin/resolve", ['revision' => 3, 'amount' => '0', 'reason' => 'Pickup unavailable'])
            ->assertOk()->assertJsonPath('claim.statuss', 'completed')->assertJsonPath('claim.refund_cents', 13500);
        $this->postJson("$admin/review", ['revision' => 2])->assertConflict();
        $this->getJson('/api/admin/audit?target=claim')->assertOk()->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.darbiba', 'rental_resolve')->assertJsonPath('data.0.objekta_id', $booking->getKey())
            ->assertJsonPath('data.1.darbiba', 'rental_review');
        $this->assertSame(13500, $this->transport->refunds[0]['amount']);
        $this->assertDatabaseCount('drosibas_nauda', 0);
    }

    public function test_existing_booking_without_terms_is_not_subject_to_new_fee(): void
    {
        $booking = $this->prepare();
        $terms = $booking->pricing_snapshot;
        unset($terms['no_show']);
        $booking->update(['pricing_snapshot' => $terms]);
        $this->travel(4)->hours();
        $this->postJson(dirname($this->path).'/claim/no_show', ['revision' => 0, 'reason' => 'Absent'])->assertConflict();
        $this->assertEmpty($this->transport->refunds);
    }

    public function test_no_show_recovers_a_lost_refund_without_double_payment_and_allows_only_verified_retry(): void
    {
        $booking = $this->report();
        $this->transport->loseRefundResponse = true;
        $path = dirname($this->path).'/claim';
        $this->postJson("$path/accept", ['revision' => 1])->assertOk()->assertJsonPath('claim.statuss', 'settling');
        $this->assertFalse($this->vehicle->rezervacijas()->blocking()->exists());
        $this->travel(2)->minutes();
        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->getJson($path)->assertJsonPath('claim.statuss', 'completed');
        $this->assertCount(1, $this->transport->refunds);
        $this->transport->loseRefundResponse = false;
        $this->transport->refunds[0]['status'] = 'failed';
        $this->transport->intent['latest_charge']['amount_refunded'] = 0;
        app(StripePayments::class)->sync($booking->maksajumi()->first(), readRefunds: true);
        $revision = $this->getJson($path)->assertJsonPath('claim.statuss', 'refund_failed')->json('claim.revision');
        $retry = '/api/admin/claims/'.$booking->getKey().'/retry';
        $this->postJson($retry, compact('revision'))->assertForbidden();
        Sanctum::actingAs(Persona::forceCreate(['loma' => 'administrators', 'epasts' => 'admin@example.test', 'email_verified_at' => now()]));
        $this->postJson($retry, compact('revision'))->assertOk()->assertJsonPath('claim.statuss', 'completed');
        $this->postJson($retry, compact('revision'))->assertConflict();
        $this->assertCount(2, $this->transport->refunds);
        $this->assertSame(16750, $this->transport->refunds[1]['amount']);
    }

    public function test_silence_never_triggers_a_charge_and_admin_review_requires_the_wait_period(): void
    {
        $booking = $this->report();
        Sanctum::actingAs(Persona::forceCreate(['loma' => 'administrators', 'epasts' => 'admin@example.test', 'email_verified_at' => now()]));
        $path = '/api/admin/claims/'.$booking->getKey();
        $this->postJson("$path/review", ['revision' => 1])->assertConflict();
        $this->travel(48)->hours();
        $this->artisan('rentals:notify')->assertSuccessful();
        $this->artisan('rentals:notify')->assertSuccessful();
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('rental_notices')->where('event', 'unanswered')->count());
        $this->postJson("$path/review", ['revision' => 1])->assertOk()->assertJsonPath('claim.statuss', 'review');
        $this->assertEmpty($this->transport->refunds);
        $this->postJson("$path/resolve", ['revision' => 2, 'amount' => '67.51', 'reason' => 'Too high'])->assertUnprocessable();
        $this->postJson("$path/resolve", ['revision' => 2, 'amount' => '67.50', 'reason' => 'Confirmed'])
            ->assertOk()->assertJsonPath('claim.awarded_cents', 6750)->assertJsonPath('claim.statuss', 'completed');
    }
}
