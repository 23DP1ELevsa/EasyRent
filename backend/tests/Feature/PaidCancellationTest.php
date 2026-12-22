<?php

namespace Tests\Feature;

use App\Models\Persona;
use App\Models\Rezervacija;
use App\Payments\StripePayments;
use App\Support\RentalAvailability;
use App\Support\VehicleSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Fixtures\CreatesHandover;
use Tests\TestCase;

final class PaidCancellationTest extends TestCase
{
    use CreatesHandover, RefreshDatabase;

    private function admin(): void
    {
        Sanctum::actingAs(Persona::forceCreate([
            'loma' => 'administrators', 'epasts' => 'admin@example.test', 'email_verified_at' => now(),
        ]));
    }

    private function occupied(Rezervacija $booking): bool
    {
        return RentalAvailability::overlapping($this->vehicle->rezervacijas(),
            $booking->sakuma_laiks, $booking->beigu_laiks)->blocking()->exists();
    }

    public function test_request_holds_period_until_owner_approves_and_preserves_signed_contract(): void
    {
        $booking = $this->prepare();
        $base = dirname($this->path);
        $pdf = $this->getJson("$base/ligums/paraksti/pdf")->assertOk()->getContent();
        $this->postJson("$base/claim/request_cancel", ['revision' => 0])->assertForbidden();
        Sanctum::actingAs($this->client);
        $this->getJson('/api/rezervacijas')->assertJsonPath('0.can_cancel_paid', true);
        $this->getJson("$base/claim")->assertOk()->assertJsonPath('booking.can_cancel_paid', true);
        $this->postJson("$base/claim/request_cancel", ['revision' => 0, 'amount' => '1'])->assertUnprocessable();
        $this->postJson("$base/claim/request_cancel", ['revision' => 0])->assertOk()
            ->assertJsonPath('claim.statuss', 'waiting')->assertJsonPath('claim.amount_cents', 23500);
        $this->postJson("$base/claim/request_cancel", ['revision' => 0])->assertConflict();
        $this->postJson("$base/claim/approve_cancel", ['revision' => 1])->assertForbidden();
        $this->postJson("$base/claim/accept", ['revision' => 1])->assertConflict();
        $this->assertTrue($this->occupied($booking));
        $this->assertEmpty($this->transport->refunds);
        Sanctum::actingAs($this->owner);
        $this->edit('save', 0, [])->assertConflict();
        $this->postJson("$base/claim/approve_cancel", ['revision' => 1])->assertOk()
            ->assertJsonPath('booking.reservation_status', 'cancelled')
            ->assertJsonPath('booking.deposit.refunded_cents', 10000)
            ->assertJsonPath('booking.maksajumi.0.refund_status', 'succeeded')
            ->assertJsonPath('claim.statuss', 'completed');
        $this->postJson("$base/claim/approve_cancel", ['revision' => 1])->assertConflict();
        $this->edit('save', 0, [])->assertConflict();
        $this->assertFalse($this->occupied($booking));
        RentalAvailability::checkPeriod($this->vehicle, $booking->sakuma_laiks, $booking->beigu_laiks);
        $day = $booking->sakuma_laiks->toImmutable()->addDay()->startOfDay();
        $schedule = app(VehicleSchedule::class)->read($this->vehicle, $day, $day->addDay(), false);
        $this->assertSame('free', $schedule['days'][$day->toDateString()]['status']);
        $this->assertSame($pdf, $this->getJson("$base/ligums/paraksti/pdf")->assertOk()->getContent());
        $this->getJson('/api/rezervacijas')->assertJsonPath('0.reservation_status', 'cancelled')
            ->assertJsonPath('0.invoice_available', true)->assertJsonPath('0.can_cancel_paid', false);
        app(StripePayments::class)->sync($booking->maksajumi()->first(), readRefunds: true);
        $this->assertCount(1, $this->transport->refunds);
        $this->assertSame(23500, $this->transport->refunds[0]['amount']);
    }

    public function test_provider_requires_reason_notifies_client_and_refunds_without_deposit(): void
    {
        $this->vehicle->update(['deposit_cents' => 0, 'deposit_terms' => null]);
        $booking = $this->prepare();
        $this->travel(25)->minutes();
        $url = dirname($this->path).'/claim/cancel_booking';
        $this->postJson($url, ['revision' => 0, 'reason' => '  '])->assertUnprocessable();
        $input = ['revision' => 0, 'reason' => 'Broken engine'];
        $this->postJson($url, $input)->assertOk()->assertJsonPath('claim.history.0.details.reason', 'Broken engine')
            ->assertJsonPath('claim.refund_cents', 13500);
        $this->postJson($url, $input)->assertConflict();
        Sanctum::actingAs($this->client);
        $this->postJson($url, $input)->assertForbidden();
        $this->assertDatabaseHas('rental_notices', ['event' => 'booking_cancelled', 'persona_id' => $this->client->getKey()]);
        $this->assertFalse($this->occupied($booking));
        $this->assertSame(13500, $this->transport->refunds[0]['amount']);
        $this->assertCount(1, $this->transport->refunds);
    }

    public function test_dispute_requires_admin_decision_and_cannot_deduct_money(): void
    {
        $booking = $this->prepare();
        $path = dirname($this->path).'/claim';
        Sanctum::actingAs($this->client);
        $this->postJson("$path/request_cancel", ['revision' => 0])->assertOk();
        Sanctum::actingAs($this->owner);
        $this->postJson("$path/contest_cancel", ['revision' => 1, 'reason' => 'Please review'])->assertOk();
        $this->postJson("$path/approve_cancel", ['revision' => 2])->assertConflict();
        $this->admin();
        $admin = '/api/admin/claims/'.$booking->getKey();
        $this->postJson("$admin/review", ['revision' => 2])->assertOk();
        $input = ['revision' => 3, 'reason' => 'Approved'];
        $this->postJson("$admin/resolve", $input + ['amount' => '10'])->assertConflict();
        $this->assertTrue($this->occupied($booking));
        $this->assertEmpty($this->transport->refunds);
        $this->postJson("$admin/grant_cancel", $input)->assertOk()->assertJsonPath('claim.refund_cents', 23500);
        $this->assertSame(23500, $this->transport->refunds[0]['amount']);
    }

    public function test_declined_request_keeps_history_and_allows_separate_no_show_only(): void
    {
        $booking = $this->prepare();
        $path = dirname($this->path).'/claim';
        Sanctum::actingAs($this->client);
        $this->postJson("$path/request_cancel", ['revision' => 0])->assertOk();
        $this->travel(49)->hours();
        $this->admin();
        $admin = '/api/admin/claims/'.$booking->getKey();
        $this->postJson("$admin/review", ['revision' => 1])->assertOk();
        $this->postJson("$admin/deny_cancel", ['revision' => 2, 'reason' => 'Not agreed'])->assertOk();
        Sanctum::actingAs($this->owner);
        $this->postJson("$path/no_show", ['revision' => 3, 'reason' => 'Absent'])->assertOk()
            ->assertJsonPath('claim.kind', 'no_show')->assertJsonPath('claim.history.2.event', 'cancel_denied');
        $this->postJson("$path/cancel_booking", ['revision' => 4, 'reason' => 'Late'])->assertConflict();
        Sanctum::actingAs($this->client);
        $this->postJson("$path/request_cancel", ['revision' => 4])->assertConflict();
        $this->assertEmpty($this->transport->refunds);
    }

    public function test_early_handover_precludes_both_cancellations_and_return_remains_available(): void
    {
        $this->prepare();
        $base = dirname($this->path);
        $this->edit('submit', 0, $this->fields)->assertOk();
        Sanctum::actingAs($this->client);
        $this->edit('approve', 1, ['damage' => 'Old scratch'])->assertOk();
        foreach ([$this->client, $this->owner] as $actor) {
            Sanctum::actingAs($actor);
            $this->postJson($this->begin($this->path, 'review'), ['action' => 'confirm'])->assertOk();
        }
        $this->postJson("$base/claim/cancel_booking", ['revision' => 0, 'reason' => 'Late'])->assertConflict();
        $this->getJson("$base/atdosana")->assertJsonPath('available', true);
        Sanctum::actingAs($this->client);
        $this->postJson("$base/claim/request_cancel", ['revision' => 0])->assertConflict();
        $this->assertEmpty($this->transport->refunds);
    }

    public function test_lost_response_reconciles_once_and_tracks_stripe_state(): void
    {
        $booking = $this->prepare();
        $path = dirname($this->path).'/claim';
        $this->transport->loseRefundResponse = true;
        $this->postJson("$path/cancel_booking", ['revision' => 0, 'reason' => 'Repair'])->assertOk()
            ->assertJsonPath('claim.statuss', 'settling');
        $this->assertFalse($this->occupied($booking));
        $this->transport->refunds[0]['status'] = 'pending';
        $this->travel(2)->minutes();
        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->getJson($path)->assertJsonPath('claim.statuss', 'settling')->assertJsonPath('booking.deposit.refunded_cents', 0);
        $this->transport->refunds[0]['status'] = 'succeeded';
        $this->travel(3)->minutes();
        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->getJson($path)->assertJsonPath('claim.statuss', 'completed')->assertJsonPath('booking.deposit.refunded_cents', 10000);
        $this->assertCount(1, $this->transport->refunds);
    }

    public function test_rejected_stripe_request_requires_manual_review_without_a_second_post(): void
    {
        $booking = $this->prepare();
        $path = dirname($this->path).'/claim';
        $this->transport->rejectRefund = true;
        $this->postJson("$path/cancel_booking", ['revision' => 0, 'reason' => 'Repair'])->assertOk()
            ->assertJsonPath('claim.error_code', 'manual_review')->assertJsonPath('booking.deposit.refunded_cents', 0);
        $this->transport->rejectRefund = false;
        app(StripePayments::class)->sync($booking->maksajumi()->first(), readRefunds: true);
        $this->assertEmpty($this->transport->refunds);
    }

    public function test_external_partial_refund_blocks_post_and_full_manual_refund_is_recognized(): void
    {
        $stripe = $this->stripe();
        $base = $this->book();
        $this->postJson("$base/claim/request_cancel", ['revision' => 0])->assertConflict();
        $this->postJson("$base/payment-intent")->assertOk();
        $payment = Rezervacija::sole()->maksajumi()->first();
        $refund = [
            'object' => 'refund', 'status' => 'succeeded', 'created' => time(), 'currency' => 'eur',
            'payment_intent' => $payment->stripe_intent_id, 'charge' => $payment->stripe_charge_id,
        ];
        $stripe->refunds[] = $refund + ['id' => 're_first', 'amount' => 10000];
        $stripe->intent['latest_charge']['amount_refunded'] = 10000;
        Sanctum::actingAs($this->owner);
        $this->postJson("$base/claim/cancel_booking", ['revision' => 0, 'reason' => 'Unavailable'])->assertOk()
            ->assertJsonPath('claim.error_code', 'manual_review')->assertJsonPath('booking.maksajumi.0.refund_status', 'partial');
        $stripe->refunds[] = $refund + ['id' => 're_second', 'amount' => 13500];
        $stripe->intent['latest_charge']['amount_refunded'] = 23500;
        app(StripePayments::class)->sync($payment, readRefunds: true);
        $this->getJson("$base/claim")->assertJsonPath('claim.statuss', 'completed')
            ->assertJsonPath('booking.deposit.refunded_cents', 10000);
        $this->assertEmpty(array_filter($stripe->requests, fn ($r) => $r[0] === 'post' && $r[1] === '/v1/refunds'));
    }

    public function test_only_admin_can_retry_a_verified_failure_and_old_revision_cannot_replay_it(): void
    {
        $booking = $this->prepare();
        $path = dirname($this->path).'/claim';
        $this->postJson("$path/cancel_booking", ['revision' => 0, 'reason' => 'Repair'])->assertOk();
        $this->transport->refunds[0]['status'] = 'failed';
        $this->transport->intent['latest_charge']['amount_refunded'] = 0;
        app(StripePayments::class)->sync($booking->maksajumi()->first(), readRefunds: true);
        $revision = $this->getJson($path)->assertJsonPath('claim.statuss', 'refund_failed')->json('claim.revision');
        $retry = '/api/admin/claims/'.$booking->getKey().'/retry';
        $this->postJson($retry, compact('revision'))->assertForbidden();
        $this->admin();
        $this->postJson($retry, compact('revision'))->assertOk()->assertJsonPath('claim.statuss', 'completed');
        $this->postJson($retry, compact('revision'))->assertConflict();
        $this->assertSame(['failed', 'succeeded'], array_column($this->transport->refunds, 'status'));
        $this->assertSame(23500, $this->transport->refunds[1]['amount']);
    }
}
