<?php

namespace Tests\Feature;

use App\Models\Maksajums;
use App\Models\Persona;
use App\Models\Pretenzija;
use App\Models\Rezervacija;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Fixtures\CreatesRentalAgreement;
use Tests\TestCase;

final class AdminOperationsTest extends TestCase
{
    use CreatesRentalAgreement, RefreshDatabase;

    private function admin(): void
    {
        Sanctum::actingAs(Persona::forceCreate([
            'loma' => 'administrators', 'epasts' => 'admin@example.test', 'email_verified_at' => now(),
        ]));
    }

    private function paid(): Rezervacija
    {
        $this->vehicle->update(['deductible_cents' => 13500]);
        $this->stripe();
        $this->postJson($this->book().'/payment-intent')->assertOk();
        $this->admin();

        return Rezervacija::sole();
    }

    public function test_admin_read_only_details_are_scoped_and_loaded_separately(): void
    {
        $booking = $this->paid();
        $id = $booking->getKey();
        $payment = Maksajums::sole()->getKey();
        $base = "/api/admin/bookings/$id";
        $this->getJson('/api/admin/bookings?q=Test+Model')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonMissingPath('data.0.ligums')->assertJsonMissingPath('data.0.deposit');
        $this->getJson($base)->assertOk()->assertJsonPath('pricing_snapshot.deductible_cents', 13500)
            ->assertJsonPath('deposit_status', 'paid')->assertJsonPath('ligums.versija', '1.0')
            ->assertJsonMissingPath('ligums.saturs')->assertJsonMissingPath('deposit.refund_key');
        $this->getJson('/api/admin/deposits')->assertJsonMissingPath('data.0.history');
        $this->getJson("/api/admin/deposits/$id")->assertOk()->assertJsonStructure(['history', 'evidence']);
        $this->getJson("/api/admin/payments/$payment/details")->assertOk()->assertJsonMissingPath('sync_token');
        $this->getJson("$base/history")->assertOk()->assertJsonStructure(['data' => [['at', 'source', 'event']]])
            ->assertJsonFragment(['source' => 'contract'])->assertJsonFragment(['source' => 'deposit']);
        $this->patchJson($base, ['kopa_summa' => 0])->assertStatus(405);
        Sanctum::actingAs($this->client);
        foreach ([$base, "$base/history", "/api/admin/payments/$payment/details", "/api/admin/deposits/$id"] as $path) {
            $this->getJson($path)->assertForbidden();
        }
    }

    public function test_lifecycle_and_filters_match_counts_independently_of_payment_status(): void
    {
        $booking = $this->paid();
        $now = now();
        $past = $now->copy()->subHour();
        $fields = ['cancelled_at', 'no_show_reported_at', 'no_show_closed_at', 'returned_at', 'return_signed_at', 'faktiskais_sakums'];
        foreach ([
            'upcoming' => [],
            'pickup' => ['sakuma_laiks' => $past],
            'inUse' => ['faktiskais_sakums' => $past],
            'overdue' => ['faktiskais_sakums' => $past, 'beigu_laiks' => $now],
            'received' => ['faktiskais_sakums' => $past, 'returned_at' => $now, 'beigu_laiks' => $now],
            'completed' => ['returned_at' => $past, 'return_signed_at' => $now],
            'cancelled' => ['cancelled_at' => $now],
            'no_show_pending' => ['no_show_reported_at' => $now],
            'no_show' => ['no_show_reported_at' => $past, 'no_show_closed_at' => $now],
            'uncollected' => ['beigu_laiks' => $now],
        ] as $state => $changes) {
            Rezervacija::whereKey($booking->getKey())->update($changes + array_fill_keys($fields, null) + [
                'return_required' => true, 'sakuma_laiks' => $now->copy()->addHour(), 'beigu_laiks' => $now->copy()->addHours(2),
            ]);
            $this->getJson("/api/admin/bookings?status=apmaksata&lifecycle=$state&sort=lifecycle")
                ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.lifecycle', $state);
            $this->getJson('/api/admin/dashboard')->assertOk()->assertJsonPath('lifecycle.'.$state, 1);
        }
        Rezervacija::query()->update(['apmaksas_statuss' => 'neapmaksata', 'expires_at' => $past]);
        $this->getJson('/api/admin/bookings?lifecycle=expired')->assertJsonPath('total', 1);
        $this->getJson('/api/admin/bookings?lifecycle=invalid')->assertUnprocessable();
    }

    public function test_period_buckets_and_refunds_do_not_multiply_deposit_or_mix_payment_modes(): void
    {
        $this->paid();
        $payment = Maksajums::sole();
        $this->assertSame('235.00', $payment->summa);
        foreach (['succeeded', 'failed', 'succeeded'] as $i => $state) {
            $payment->refunds()->create([
                'stripe_refund_id' => 'ref_'.$i, 'amount_cents' => 1200, 'status' => $state,
                'requested_at' => now(), 'refunded_at' => $state === 'succeeded' ? now() : null,
            ]);
        }
        foreach (['test' => true, 'live' => false, 'legacy' => null] as $mode => $value) {
            $payment->update(['is_test' => $value]);
            $response = $this->getJson('/api/admin/dashboard?days=7')->assertOk()
                ->assertJsonPath('series.6.bookings', 1)->assertJsonPath('series.6.registrations', 3)
                ->assertJsonPath("series.6.$mode", 1)->assertJsonPath("money.$mode.rental_cents", 13500)
                ->assertJsonPath("money.$mode.deposit_cents", 10000)->assertJsonPath("money.$mode.refunded_cents", 2400);
            $this->assertSame(2400, array_sum(array_column($response->json('money'), 'refunded_cents')));
            $this->getJson("/api/admin/payments?mode=$mode")->assertJsonPath('total', 1);
        }
        $this->travel(7)->days();
        $this->getJson('/api/admin/dashboard?days=7')->assertJsonPath('money.legacy.rental_cents', 0);
        $this->getJson('/api/admin/dashboard?days=30')->assertJsonPath('money.legacy.rental_cents', 13500);
    }

    public function test_riga_midnight_and_late_capture_are_reported_on_the_correct_day(): void
    {
        $booking = $this->paid();
        $this->travelTo(now()->setTime(22, 30));
        $booking->maksajumi()->update(['paid_at' => now(), 'rekins' => null]);
        $this->getJson('/api/admin/dashboard?days=7')->assertOk()
            ->assertJsonPath('series.6.date', '2026-12-02')->assertJsonPath('series.6.test', 1)
            ->assertJsonPath('series.5.bookings', 1)->assertJsonPath('money.test.unallocated_cents', 23500)
            ->assertJsonPath('money.test.rental_cents', 0)->assertJsonPath('money.test.deposit_cents', 0);
        $this->getJson('/api/admin/bookings?from=2026-12-02')->assertJsonPath('total', 0);
        $this->getJson('/api/admin/payments?status=apstiprinats&from=2026-12-02&to=2026-12-02')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/admin/payments?status=apstiprinats&to=2026-12-01')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_overlapping_holds_exclude_adjacent_expired_and_cancelled_bookings(): void
    {
        $booking = $this->paid();
        $next = $booking->replicate();
        $next->sakuma_laiks = $booking->beigu_laiks;
        $next->beigu_laiks = $booking->beigu_laiks->copy()->addDay();
        $next->apmaksas_statuss = 'neapmaksata';
        $next->expires_at = now()->addMinutes(15);
        $next->save();
        $path = '/api/admin/bookings?issue=conflict';
        $this->getJson($path)->assertOk()->assertJsonPath('total', 0);
        $next->update(['sakuma_laiks' => $booking->beigu_laiks->copy()->subMinute()]);
        $this->getJson($path)->assertJsonPath('total', 2);
        $next->forceFill(['cancelled_at' => now()])->save();
        $this->getJson($path)->assertJsonPath('total', 0);
        $next->forceFill(['cancelled_at' => null, 'expires_at' => now()])->save();
        $this->getJson($path)->assertJsonPath('total', 0);
    }

    public function test_attention_is_actionable_without_duplicate_refund_counts(): void
    {
        $booking = $this->paid();
        $id = $booking->getKey();
        $next = $booking->replicate();
        $next->sakuma_laiks = now()->addHours(12);
        $next->beigu_laiks = now()->addDays(3);
        $next->save();
        $booking->forceFill(['faktiskais_sakums' => now()->subDay(), 'sakuma_laiks' => now()->subDay(), 'beigu_laiks' => now()])->save();
        Pretenzija::forceCreate(['rezervacija_id' => $next->getKey(), 'kind' => 'cancellation', 'statuss' => 'disputed', 'amount_cents' => 200]);
        $booking->deposit()->update(['statuss' => 'refund_failed', 'error_code' => 'refund_failed']);
        $booking->maksajumi()->update(['refund_status' => 'failed']);
        $this->getJson('/api/admin/dashboard')->assertOk()->assertJsonPath('open_claims', 1)
            ->assertJsonPath('disputes', 1)->assertJsonPath('urgent', 1)->assertJsonPath('conflicts', 1)
            ->assertJsonPath('financial_errors', 1)->assertJsonPath('refund_errors', 1);
        $this->getJson('/api/admin/claims?status=urgent')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/admin/bookings?issue=refund')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.rezervacija_id', $id);
        $this->getJson('/api/admin/bookings?issue=conflict')->assertOk()->assertJsonPath('data.0.rezervacija_id', $next->getKey());
        $booking->forceFill(['returned_at' => now()])->save();
        $this->getJson('/api/admin/bookings?issue=conflict')->assertJsonPath('total', 0);
        $this->getJson('/api/admin/bookings?per_page=1&page=2')->assertJsonPath('data.0.rezervacija_id', $id);
    }
}
