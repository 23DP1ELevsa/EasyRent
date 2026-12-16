<?php

namespace Tests\Feature;

use App\Models\Persona;
use App\Models\Rezervacija;
use App\Models\Transportlidzeklis;
use App\Models\TransportliedzieklsVeids;
use App\Support\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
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
        $this->postJson("$path/pay")->assertForbidden();
        $this->postJson('/api/rezervacijas/quote', $this->period('09:00', '10:01'))->assertConflict();
        $this->postJson('/api/rezervacijas/quote', $this->period('11:59', '13:00'))->assertConflict();
        $this->postJson('/api/rezervacijas', $this->quoted($this->period('12:00', '13:00')))->assertCreated();
        Sanctum::actingAs($this->owner);
        $this->getJson('/api/rezervacijas')->assertJsonCount(2)->assertJsonPath('0.reservation_status', 'pending_payment');
        $this->putJson($this->path, ['blocked_dates' => ['2026-12-16']])->assertConflict();
    }

    public function test_deadline_releases_period_without_scheduler_and_late_deposit_stays_in_wallet(): void
    {
        $payload = $this->quoted($this->period());
        $id = $this->postJson('/api/rezervacijas', $payload)->assertCreated()->json('rezervacija_id');
        $path = "/api/rezervacijas/$id";
        $this->postJson("$path/pay")->assertConflict();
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
        Wallet::credit($this->client->klients->getKey(), 5000, 'late');
        $this->postJson("$path/pay")->assertConflict()->assertJsonPath('reservation_status', 'expired');
        $this->deleteJson($path)->assertConflict();
        $this->getJson($path)->assertOk()->assertJsonPath('expired_at', now()->toISOString())->assertJsonPath('wallet_balance', '50.00');
        $this->assertDatabaseEmpty('maksajums');
        $this->assertDatabaseCount('wallet_entries', 1);
        $this->postJson('/api/rezervacijas', $payload)->assertConflict();
        $this->postJson('/api/rezervacijas', $this->quoted($this->period()))->assertCreated();
        $this->assertDatabaseCount('rezervacija', 2);
    }

    public function test_fixed_price_survives_top_up_and_rate_change_and_payment_survives_expiry(): void
    {
        $this->vehicle->update(['daily_pricing_type' => 'fixed', 'daily_return_time' => '09:00']);
        $period = ['beigu_laiks' => '2026-12-17T09:01:00+02:00'] + $this->period();
        $id = $this->postJson('/api/rezervacijas', $this->quoted($period))->assertCreated()
            ->assertJsonPath('pricing_snapshot.units', 2)->assertJsonPath('kopa_summa', '100.00')->json('rezervacija_id');
        $path = "/api/rezervacijas/$id";
        $this->postJson("$path/pay")->assertConflict();
        $this->vehicle->update(['dienas_nomas_cena' => '75.00', 'daily_return_time' => '10:00']);
        $this->travel(899)->seconds();
        Wallet::credit($this->client->klients->getKey(), 12000, 'top-up');
        $this->getJson($path)->assertJsonPath('wallet_balance', '120.00')->assertJsonPath('pricing_snapshot.settings.daily_return_time', '09:00');
        $this->postJson("$path/pay")->assertOk()->assertJsonPath('maksajums.summa', '100.00');
        $this->travel(1)->minute();
        $this->artisan('reservations:expire')->assertSuccessful();
        $this->postJson("$path/pay")->assertConflict();
        $this->deleteJson($path)->assertConflict();
        $this->getJson($path)->assertJsonPath('reservation_status', 'confirmed')->assertJsonPath('expired_at', null)
            ->assertJsonPath('wallet_balance', '20.00');
        $this->assertDatabaseCount('maksajums', 1);
        $this->assertDatabaseCount('wallet_entries', 2);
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
            $this->postJson("$path/pay")->assertConflict();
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
        Wallet::credit($this->client->klients->getKey(), 5000, 'deposit');
        $this->vehicle->update(['statuss' => 'aiznemts']);
        $this->postJson("/api/rezervacijas/$id/pay")->assertConflict();
        $this->assertDatabaseEmpty('maksajums');
        $this->getJson("/api/rezervacijas/$id")->assertJsonPath('reservation_status', 'pending_payment')
            ->assertJsonPath('wallet_balance', '50.00');
    }

    public function test_deadline_crossed_during_debit_rolls_back_the_entire_transaction(): void
    {
        $clientId = $this->client->klients->getKey();
        Wallet::credit($clientId, 5000, 'deposit');
        $id = $this->postJson('/api/rezervacijas', $this->quoted($this->period()))->assertCreated()->json('rezervacija_id');
        $this->travel(899)->seconds();
        DB::listen(function ($query) {
            if (str_starts_with($query->sql, 'insert into') && str_contains($query->sql, 'wallet_entries')) {
                $this->travel(1)->second();
            }
        });
        $this->postJson("/api/rezervacijas/$id/pay")->assertConflict();
        $this->assertDatabaseEmpty('maksajums');
        $this->assertDatabaseEmpty('rezervaciju_rekinu_arhivs');
        $this->assertDatabaseCount('wallet_entries', 1);
        $this->assertSame(5000, $this->client->klients->fresh()->balance_cents);
        $this->getJson("/api/rezervacijas/$id")->assertJsonPath('reservation_status', 'expired');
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

    public function test_quote_consent_overlap_wallet_and_snapshot(): void
    {
        $period = $this->period();
        $old = $this->quoted($period);
        $this->vehicle->update($this->hourly());
        $changed = $this->postJson('/api/rezervacijas', $old)->assertConflict()->assertJsonPath('total', '30.00');
        $this->assertDatabaseEmpty('rezervacija');
        $id = $this->postJson('/api/rezervacijas', $period + ['quote_token' => $changed->json('quote_token'), 'kopa_summa' => 1])
            ->assertCreated()->assertJsonPath('kopa_summa', '30.00')->json('rezervacija_id');
        $pay = "/api/rezervacijas/$id/pay";
        $this->postJson($pay)->assertConflict();
        $this->assertDatabaseEmpty('maksajums');
        Wallet::credit($this->client->klients->getKey(), 3001, 'deposit');
        $this->vehicle->update(['hourly_price' => '10.00']);
        $this->postJson($pay)->assertOk()->assertJsonPath('maksajums.summa', '30.00');
        $this->postJson($pay)->assertConflict();
        $this->getJson('/api/rezervacijas/wallet')->assertJsonPath('balance', '0.01');
        $this->assertDatabaseCount('wallet_entries', 2);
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

    public function test_duplicate_deposit_and_tampered_confirmation_do_not_change_the_balance(): void
    {
        $clientId = $this->client->klients->getKey();
        Wallet::credit($clientId, 5000, 'test-credit');
        $this->artisan('wallet:credit', ['client' => $clientId, 'eur' => '50.00', 'reference' => 'test-credit'])
            ->expectsConfirmation("Credit client #$clientId with 50.00 EUR?", 'yes')->assertFailed();
        $this->getJson('/api/profile/deletion-check')->assertJsonPath('can_delete', false)
            ->assertJsonPath('reason', 'wallet_balance');
        $this->postJson('/api/rezervacijas', $this->period())->assertConflict();
        $this->postJson('/api/rezervacijas', $this->period('11:00', '12:00') + $this->quoted($this->period()))->assertConflict();
        $this->assertDatabaseEmpty('rezervacija');
        $this->assertDatabaseCount('wallet_entries', 1);
        $this->getJson('/api/rezervacijas/wallet')->assertJsonPath('balance', '50.00');
    }

    public function test_an_archive_failure_rolls_back_the_payment_and_debit(): void
    {
        $clientId = $this->client->klients->getKey();
        Wallet::credit($clientId, 5000, 'test-credit');
        $id = $this->postJson('/api/rezervacijas', $this->quoted($this->period()))->assertCreated()->json('rezervacija_id');
        Crypt::shouldReceive('encryptString')->once()->andThrow(new \RuntimeException('Test'));
        $this->postJson("/api/rezervacijas/$id/pay")->assertServerError();
        $this->assertDatabaseEmpty('maksajums');
        $this->assertDatabaseCount('wallet_entries', 1);
        $this->assertSame('neapmaksata', Rezervacija::findOrFail($id)->apmaksas_statuss);
        $this->assertSame(5000, $this->client->klients->fresh()->balance_cents);
        Mail::assertNothingSent();
    }

    public function test_old_booking_without_snapshot_remains_payable_at_its_original_price(): void
    {
        $this->assertSame('24h', $this->vehicle->daily_pricing_type);
        $clientId = $this->client->klients->getKey();
        $booking = Rezervacija::create(['klients_id' => $clientId, 'rezervacijas_datums' => today(),
            'apmaksas_statuss' => 'neapmaksata', 'kopa_summa' => '42.33'] + $this->period());
        Wallet::credit($clientId, 4233, 'deposit');
        $this->postJson('/api/rezervacijas/'.$booking->getKey().'/pay')->assertOk()
            ->assertJsonPath('rezervacija.pricing_snapshot', null)->assertJsonPath('maksajums.summa', '42.33');
    }
}
