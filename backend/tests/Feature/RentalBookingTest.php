<?php

namespace Tests\Feature;

use App\Models\Persona;
use App\Models\Rezervacija;
use App\Models\Transportlidzeklis;
use App\Models\TransportliedzieklsVeids;
use App\Support\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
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
