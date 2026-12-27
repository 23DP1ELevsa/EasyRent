<?php

namespace Tests\Feature;

use App\Models\Persona;
use App\Models\Rezervacija;
use App\Support\AdminChanges;
use App\Models\TransportliedzieklsVeids;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Process;
use Tests\Fixtures\VehicleImages;
use Tests\TestCase;

class AccountConcurrencyTest extends TestCase
{
    private const PASSWORD = 'Secret123!';

    #[Group('mysql-race')]
    public function test_booking_and_account_deletion_are_serialized_for_both_parties(): void
    {
        $this->migrateDisposableDatabase();

        foreach (['klients', 'pakalpojumu_sniedzejs'] as $role) {
            foreach ([true, false] as $deleteFirst) {
                $this->assertRace($role, $deleteFirst);
            }
        }
    }

    #[Group('mysql-race')]
    public function test_simultaneous_email_confirmations_issue_only_one_token(): void
    {
        $this->migrateDisposableDatabase();
        $frontend = 'https://easyrent.vip';
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'app.frontend_url' => $frontend,
            'mail.default' => 'array',
            'session.driver' => 'database',
            'sanctum.stateful' => ['easyrent.vip'],
        ]);
        $headers = ['Referer' => $frontend.'/verify-email'];
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Race Tester',
            'email' => 'activation@example.test',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'loma' => 'klients',
            'lietotajvards' => 'activationrace',
            'kontakttalrunis' => '+37120000000',
            'bankas_konts' => 'LV80BANK0000435195001',
        ], $headers)->assertCreated();
        $cookie = config('session.cookie');
        $this->withCredentials()->withCookie($cookie, $response->getCookie($cookie)->getValue());
        $mail = Mail::mailer('array')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        preg_match('/verify-email#([^\s]+)/', $mail->getTextBody(), $fragment);
        parse_str($fragment[1], $link);
        $path = '/api/auth/verification/confirm';

        $worker = $this->worker([
            'method' => 'POST',
            'path' => $path,
            'body' => $link,
            'referer' => $headers['Referer'],
            'cookies' => [$cookie => $response->getCookie($cookie, false)->getValue()],
        ], [
            'APP_KEY' => config('app.key'),
            'APP_ENV' => 'testing',
            'SESSION_DRIVER' => 'database',
            'SANCTUM_STATEFUL_DOMAINS' => 'easyrent.vip',
        ]);

        try {
            DB::transaction(function () use ($link, $worker, $path, $headers) {
                Persona::lockActiveAccounts((int) $link['id']);
                $worker->start();
                $reachedLock = $this->reachedLock($worker);
                $this->assertTrue($reachedLock, $worker->getErrorOutput().$worker->getOutput());
                $this->assertTrue($worker->isRunning());
                $this->postJson($path, $link, $headers)->assertOk()->assertJsonStructure(['token', 'persona']);
            });

            $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
            $this->assertStringContainsString('STATUS=422', $worker->getOutput());
            $this->assertStringContainsString('invalid_verification_link', $worker->getOutput());
            $this->assertDatabaseCount('personal_access_tokens', 1);
            $this->assertDatabaseEmpty('email_verification_tokens');
        } finally {
            $worker->stop(0);
        }
    }

    #[Group('mysql-race')]
    public function test_moderation_is_serialized_with_booking_payment_and_other_administrators(): void
    {
        $this->migrateDisposableDatabase();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);

        $admin = $this->account('administrators');
        $otherAdmin = $this->account('administrators');
        $client = $this->account('klients');
        $provider = $this->account('pakalpojumu_sniedzejs');
        $client->klients()->create([]);
        $type = TransportliedzieklsVeids::create(['nosaukums' => 'Auto', 'tips' => 'auto']);
        $vehicle = $provider->pakalpojumuSniedzejs()->create([])->transportlidzekli()->create([
            'veids_id' => $type->getKey(), 'marka' => 'BMW', 'modelis' => '320d',
            'dienas_nomas_cena' => 40, 'adrese' => 'Rīga', 'statuss' => 'pieejams',
            'registracijas_numurs' => 'TEST-42',
        ]);
        $adminToken = $admin->createToken('moderation')->plainTextToken;
        $otherToken = $otherAdmin->createToken('moderation')->plainTextToken;
        $clientToken = $client->createToken('booking')->plainTextToken;
        $vehicleId = $vehicle->getKey();
        $book = [
            'transportlidzeklis_id' => $vehicleId,
            'sakuma_laiks' => now()->addDay()->toISOString(),
            'beigu_laiks' => now()->addDays(2)->toISOString(),
        ];

        $this->assertConcurrentRequest(
            ['method' => 'POST', 'path' => '/api/rezervacijas', 'body' => $book, 'token' => $clientToken, 'wait_for_vehicle' => true],
            function (Process $worker) use ($vehicle, $adminToken, $vehicleId) {
                $vehicle->newQuery()->whereKey($vehicleId)->lockForUpdate()->firstOrFail();
                $this->startBlockedRequest($worker);
                $this->patchJson("/api/admin/vehicles/$vehicleId/visibility", ['hidden' => true, 'iemesls' => 'Concurrent hide'],
                    ['Authorization' => 'Bearer '.$adminToken])->assertOk();
            },
            409
        );
        $this->assertDatabaseEmpty('rezervacija');
        Auth::forgetGuards();
        $this->patchJson("/api/admin/vehicles/$vehicleId/visibility", ['hidden' => false, 'iemesls' => 'Restored'],
            ['Authorization' => 'Bearer '.$adminToken])->assertOk();
        Auth::forgetGuards();
        $book = $this->quoted($book, ['Authorization' => 'Bearer '.$clientToken]);
        $bookingId = $this->postJson('/api/rezervacijas', $book, ['Authorization' => 'Bearer '.$clientToken])
            ->assertCreated()->json('rezervacija_id');
        $reason = ['duration' => 'indefinite', 'iemesls' => 'Concurrent restriction'];

        $this->assertConcurrentRequest(
            ['method' => 'POST', 'path' => "/api/rezervacijas/$bookingId/payment-intent", 'body' => [], 'token' => $clientToken],
            function (Process $worker) use ($client, $adminToken, $reason) {
                Persona::lockActiveAccounts($client->getKey());
                $this->startBlockedRequest($worker);
                $this->postJson('/api/admin/users/'.$client->getKey().'/restrictions', ['veids' => 'rezervaciju_aizliegums'] + $reason,
                    ['Authorization' => 'Bearer '.$adminToken])->assertCreated();
            },
            403
        );
        $this->assertDatabaseEmpty('maksajums');
        $this->assertDatabaseHas('rezervacija', ['rezervacija_id' => $bookingId, 'apmaksas_statuss' => 'neapmaksata']);

        $block = ['veids' => 'konta_blokesana'] + $reason;
        $this->assertConcurrentRequest(
            ['method' => 'POST', 'path' => '/api/admin/users/'.$otherAdmin->getKey().'/restrictions', 'body' => $block, 'token' => $otherToken],
            function (Process $worker) use ($admin, $block, $adminToken) {
                AdminChanges::lockAdministrators();
                $this->startBlockedRequest($worker);
                $this->postJson('/api/admin/users/'.$admin->getKey().'/restrictions', $block,
                    ['Authorization' => 'Bearer '.$adminToken])->assertCreated();
            },
            409
        );
        $this->assertSame(0, $otherAdmin->restrictions()->blocking()->count());
    }

    #[Group('mysql-race')]
    public function test_concurrent_photo_writes_keep_the_listing_between_one_and_four_photos(): void
    {
        $this->migrateDisposableDatabase();
        $owner = $this->account('pakalpojumu_sniedzejs');
        $type = TransportliedzieklsVeids::create(['nosaukums' => 'Auto', 'tips' => 'auto']);
        $vehicle = $owner->pakalpojumuSniedzejs()->create([])->transportlidzekli()->create([
            'veids_id' => $type->getKey(), 'marka' => 'BMW', 'modelis' => '320d', 'dienas_nomas_cena' => 40,
            'adrese' => 'Rīga', 'statuss' => 'pieejams', 'registracijas_numurs' => 'QA-42',
        ]);
        $path = '/api/transport/'.$vehicle->getKey().'/photos';
        $token = $owner->createToken('photo-race')->plainTextToken;
        $headers = ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];
        $this->post($path, ['photos' => array_fill(0, 3, VehicleImages::file())], $headers)->assertCreated();

        $this->assertConcurrentRequest(
            ['method' => 'POST', 'path' => $path, 'token' => $token, 'body' => [], 'photo_upload' => true],
            function (Process $worker) use ($owner, $path, $headers) {
                Persona::whereKey($owner->getKey())->lockForUpdate()->firstOrFail();
                $this->startBlockedRequest($worker);
                $this->post($path, ['photos' => [VehicleImages::file()]], $headers)->assertCreated();
            },
            422
        );
        $ids = $vehicle->photos()->pluck('foto_id');
        $this->assertCount(4, $ids);
        foreach ($ids->take(2) as $photo) {
            $this->deleteJson("$path/$photo", [], $headers)->assertNoContent();
        }

        $this->assertConcurrentRequest(
            ['method' => 'DELETE', 'path' => "$path/{$ids[2]}", 'token' => $token, 'body' => []],
            function (Process $worker) use ($owner, $path, $headers, $ids) {
                Persona::whereKey($owner->getKey())->lockForUpdate()->firstOrFail();
                $this->startBlockedRequest($worker);
                $this->deleteJson("$path/{$ids[3]}", [], $headers)->assertNoContent();
            },
            422
        );
        $this->assertSame([$ids[2]], $vehicle->photos()->pluck('foto_id')->all());
    }

    #[Group('mysql-race')]
    public function test_overlapping_clients_and_duplicate_payments_are_serialized(): void
    {
        $this->migrateDisposableDatabase();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        Mail::fake();
        $owner = $this->account('pakalpojumu_sniedzejs');
        $category = TransportliedzieklsVeids::create(['nosaukums' => 'Auto', 'tips' => 'auto']);
        $vehicle = $owner->pakalpojumuSniedzejs()->create([])->transportlidzekli()->create([
            'veids_id' => $category->getKey(), 'marka' => 'BMW', 'modelis' => '320d',
            'dienas_nomas_cena' => 40, 'adrese' => 'Rīga', 'statuss' => 'pieejams',
            'registracijas_numurs' => 'QA-1',
        ]);
        $path = '/api/rezervacijas';
        foreach ([0, 1] as $i) {
            $account = $this->account('klients');
            $clients[$i] = $account->klients()->create([]);
            $tokens[$i] = $account->createToken('test')->plainTextToken;
            Auth::forgetGuards();
            $periods[$i] = $this->quoted([
                'transportlidzeklis_id' => $vehicle->getKey(),
                'sakuma_laiks' => today()->addDays(2)->addHours($i)->toISOString(),
                'beigu_laiks' => today()->addDays(2)->addHours(2 + $i)->toISOString(),
            ], ['Authorization' => 'Bearer '.$tokens[$i]]);
        }
        $this->assertConcurrentRequest(
            ['method' => 'POST', 'path' => $path, 'token' => $tokens[1], 'body' => $periods[1]],
            function (Process $worker) use ($owner, $tokens, $periods, $path) {
                Persona::lockActiveAccounts($owner->getKey());
                $this->startBlockedRequest($worker);
                $this->withToken($tokens[0])->postJson($path, $periods[0])->assertCreated();
            }, 409
        );
        $this->assertDatabaseCount('rezervacija', 1);
        $pay = $path.'/'.$vehicle->rezervacijas()->sole()->getKey().'/payment-intent';
        $this->stripe();
        $this->assertConcurrentRequest(
            ['method' => 'POST', 'path' => $pay, 'token' => $tokens[0], 'body' => []],
            function (Process $worker) use ($owner, $tokens, $pay) {
                Persona::lockActiveAccounts($owner->getKey());
                $this->startBlockedRequest($worker);
                $this->withToken($tokens[0])->postJson($pay)->assertOk();
            }, 409
        );
        $this->assertDatabaseCount('maksajums', 1);
        $this->assertDatabaseHas('maksajums', ['statuss' => 'apstiprinats', 'summa' => '40.00']);
    }

    #[Group('mysql-race')]
    public function test_same_client_across_providers_and_expiry_against_payment(): void
    {
        $this->migrateDisposableDatabase();
        $this->freezeSecond();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        Mail::fake();
        $client = $this->account('klients');
        $client->klients()->create([]);
        $token = $client->createToken('test')->plainTextToken;
        $category = TransportliedzieklsVeids::create(['nosaukums' => 'Auto', 'tips' => 'auto']);
        $path = '/api/rezervacijas';
        foreach ([0, 1] as $i) {
            $vehicle = $this->account('pakalpojumu_sniedzejs')->pakalpojumuSniedzejs()->create([])->transportlidzekli()->create([
                'veids_id' => $category->getKey(), 'marka' => 'BMW', 'modelis' => '320d',
                'dienas_nomas_cena' => 40, 'adrese' => 'Rīga', 'statuss' => 'pieejams', 'registracijas_numurs' => "QA-$i",
            ]);
            $periods[$i] = $this->quoted([
                'transportlidzeklis_id' => $vehicle->getKey(),
                'sakuma_laiks' => now()->addDay()->toISOString(), 'beigu_laiks' => now()->addDays(2)->toISOString(),
            ], ['Authorization' => 'Bearer '.$token]);
        }
        $this->assertConcurrentRequest(
            ['method' => 'POST', 'path' => $path, 'token' => $token, 'body' => $periods[1]],
            function (Process $worker) use ($client, $token, $path, $periods) {
                Persona::lockActiveAccounts($client->getKey());
                $this->startBlockedRequest($worker);
                $this->withToken($token)->postJson($path, $periods[0])->assertCreated();
            }, 409
        );
        $first = Rezervacija::sole();
        $this->assertConcurrentRequest(
            ['method' => 'POST', 'path' => "$path/{$first->getKey()}/payment-intent", 'token' => $token, 'body' => []],
            function (Process $worker) use ($first) {
                Rezervacija::lockForUpdate()->findOrFail($first->getKey());
                $this->startBlockedRequest($worker);
                $this->travelTo($first->expires_at);
                $this->assertSame(1, Rezervacija::expireDue());
            }, 409
        );
        $this->assertDatabaseEmpty('maksajums');

        $this->stripe();
        $this->withToken($token);
        unset($periods[0]['quote_token']);
        $id = $this->postJson($path, $this->quoted($periods[0]))
            ->assertCreated()->json('rezervacija_id');
        $second = Rezervacija::findOrFail($id);
        $this->travelTo($second->expires_at->subSecond());
        $this->assertConcurrentRequest(
            ['expire_at' => $second->expires_at->toISOString()],
            function (Process $worker) use ($id, $token, $path) {
                Rezervacija::lockForUpdate()->findOrFail($id);
                $this->startBlockedRequest($worker);
                $this->withToken($token)->postJson("$path/$id/payment-intent")->assertOk();
            }, 0
        );
        $this->assertSame('confirmed', $second->fresh()->reservation_status);
        $this->assertNull($second->fresh()->expired_at);
        $this->assertDatabaseCount('maksajums', 1);
        $this->assertDatabaseHas('maksajums', ['statuss' => 'apstiprinats', 'summa' => '40.00']);
    }

    #[Group('mysql-race')]
    public function test_vehicle_block_and_hold_are_serialized_in_both_orders(): void
    {
        $this->migrateDisposableDatabase();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $owner = $this->account('pakalpojumu_sniedzejs');
        $client = $this->account('klients');
        $client->klients()->create([]);
        $vehicle = $owner->pakalpojumuSniedzejs()->create([])->transportlidzekli()->create([
            'veids_id' => TransportliedzieklsVeids::create(['nosaukums' => 'Auto', 'tips' => 'auto'])->getKey(),
            'marka' => 'Test', 'modelis' => 'Car', 'registracijas_numurs' => 'TEST-1',
            'dienas_nomas_cena' => 40, 'adrese' => 'Rīga', 'statuss' => 'pieejams',
        ]);
        $providerToken = $owner->createToken('calendar')->plainTextToken;
        $clientToken = $client->createToken('booking')->plainTextToken;
        $id = $vehicle->getKey();

        foreach ([true, false] as $blockFirst) {
            Auth::forgetGuards();
            $start = now()->startOfDay()->addDays($blockFirst ? 2 : 3);
            $end = $start->copy()->addHours(3);
            $period = $this->quoted([
                'transportlidzeklis_id' => $id,
                'sakuma_laiks' => $start->toISOString(), 'beigu_laiks' => $end->toISOString(),
            ], ['Authorization' => 'Bearer '.$clientToken]);
            $book = ['method' => 'POST', 'path' => '/api/rezervacijas', 'body' => $period, 'token' => $clientToken];
            $block = ['method' => 'POST', 'path' => "/api/transport/$id/blocks", 'token' => $providerToken,
                'body' => ['start' => $start->getTimestampMs(), 'end' => $end->getTimestampMs()]];
            [$first, $second] = $blockFirst ? [$block, $book] : [$book, $block];
            $this->assertConcurrentRequest($second, function (Process $worker) use ($owner, $first) {
                Persona::lockActiveAccounts($owner->getKey());
                $this->startBlockedRequest($worker);
                $this->withToken($first['token'])->postJson($first['path'], $first['body'])->assertCreated();
            }, 409);
        }
        $this->assertDatabaseCount('perioda_blokejums', 1);
        $this->assertDatabaseCount('rezervacija', 1);
    }

    #[Group('mysql-race')]
    public function test_parallel_demo_decisions_only_accept_the_first_outcome(): void
    {
        $this->migrateDisposableDatabase();
        config(['identity.mode' => 'demo']);
        $client = $this->account('klients');
        $token = $client->createToken('identity')->plainTextToken;
        $id = $this->withToken($token)->postJson('/api/profile/identity/sessions', ['method' => 'smart_id'])
            ->assertCreated()->json('session_id');
        $path = "/api/profile/identity/sessions/$id/decision";
        $request = ['method' => 'POST', 'path' => $path, 'token' => $token, 'body' => ['action' => 'confirm']];
        $this->assertConcurrentRequest($request, function (Process $worker) use ($client, $token, $path) {
            Persona::lockActiveAccounts($client->getKey());
            $this->startBlockedRequest($worker);
            $this->withToken($token)->postJson($path, ['action' => 'reject'])->assertOk();
        }, 409);
        $this->assertDatabaseHas('identitates_verifikacija', ['session_id' => $id, 'failure_reason' => 'rejected', 'verified_at' => null]);
    }

    #[Group('mysql-race')]
    public function test_parallel_rental_signatures_archive_one_copy(): void
    {
        $this->migrateDisposableDatabase();
        config(['signing.mode' => 'demo', 'signing.early_minutes' => 60, 'rental.hold_minutes' => 15]);
        Mail::fake();
        $this->stripe();
        $owner = $this->account('pakalpojumu_sniedzejs');
        $client = $this->account('klients');
        $owner->update(['vards' => 'Demo', 'uzvards' => 'Owner']);
        $client->update(['vards' => 'Demo', 'uzvards' => 'Client']);
        $client->klients()->create([]);
        $vehicle = $owner->pakalpojumuSniedzejs()->create([])->transportlidzekli()->create([
            'veids_id' => TransportliedzieklsVeids::create(['nosaukums' => 'Auto', 'tips' => 'auto'])->getKey(),
            'marka' => 'Test', 'modelis' => 'Car', 'registracijas_numurs' => 'TEST-1',
            'dienas_nomas_cena' => 40, 'adrese' => 'Rīga', 'statuss' => 'pieejams',
        ]);
        $tokens = [$client->createToken('client')->plainTextToken, $owner->createToken('owner')->plainTextToken];
        $this->withToken($tokens[0]);
        $id = $this->postJson('/api/rezervacijas', $this->quoted([
            'transportlidzeklis_id' => $vehicle->getKey(),
            'sakuma_laiks' => now()->addMinutes(25)->toISOString(), 'beigu_laiks' => now()->addDays(3)->toISOString(),
        ]))->assertCreated()->json('rezervacija_id');
        $this->postJson("/api/rezervacijas/$id/payment-intent")->assertJsonPath('status', 'succeeded');
        $base = "/api/rezervacijas/$id/ligums";
        $paths = [];
        foreach ($tokens as $token) {
            Auth::forgetGuards();
            $review = $this->withToken($token)->getJson("$base/lv")->assertOk()->json('review.token');
            $session = $this->postJson("$base/paraksti/sessions", [
                'method' => 'smart_id', 'consent' => true, 'review' => $review,
            ])->assertOk()->json('session.id');
            $paths[] = "$base/paraksti/sessions/$session";
        }
        $request = ['method' => 'POST', 'path' => $paths[1], 'token' => $tokens[1], 'body' => ['action' => 'confirm']];
        $this->assertConcurrentRequest($request, function (Process $worker) use ($id, $paths, $tokens) {
            Rezervacija::lockForUpdate()->findOrFail($id);
            $this->startBlockedRequest($worker);
            $this->withToken($tokens[0])->postJson($paths[0], ['action' => 'confirm'])->assertOk();
        }, 200);
        $this->assertDatabaseCount('dokumenta_paraksts', 2);
        $this->assertDatabaseCount('parakstits_dokuments', 1);
        $this->getJson("$base/paraksti")->assertJsonPath('status', 'completed');
        $this->getJson("$base/paraksti/pdf")->assertOk();

        $claim = "/api/rezervacijas/$id/claim";
        Auth::forgetGuards();
        $this->withToken($tokens[0])->postJson("$claim/request_cancel", ['revision' => 0])->assertOk();
        $this->assertConcurrentRequest(['method' => 'POST', 'path' => "$claim/approve_cancel", 'token' => $tokens[1],
            'body' => ['revision' => 1]], function (Process $worker) use ($vehicle, $claim, $tokens) {
            $vehicle->newQuery()->whereKey($vehicle->getKey())->lockForUpdate()->firstOrFail();
            $this->startBlockedRequest($worker);
            $this->withToken($tokens[0])->postJson("$claim/withdraw_cancel", ['revision' => 1])->assertOk();
        }, 409);
        $this->assertDatabaseHas('pretenzija', ['rezervacija_id' => $id, 'revision' => 2, 'refund_key' => null]);
        $this->assertDatabaseMissing('pretenzijas_darbiba', ['event' => 'booking_cancelled']);
        $this->assertConcurrentInspection($id, $tokens);
        $this->assertConcurrentInspection($id, $tokens, true);

        $data = ['revision' => 2, 'amount' => '8.20', 'reason' => 'Fuel', 'clause' => 10, 'categories' => ['energy']];
        $this->assertConcurrentRequest(['method' => 'POST', 'path' => "$claim/request", 'token' => $tokens[1], 'body' => $data],
            function (Process $worker) use ($owner, $tokens, $claim, $data) {
                Persona::lockActiveAccounts($owner->getKey());
                $this->startBlockedRequest($worker);
                $this->withToken($tokens[1])->postJson("$claim/request", $data)->assertOk();
            }, 409);
        $this->assertConcurrentRequest(['method' => 'POST', 'path' => "$claim/dispute", 'token' => $tokens[0],
            'body' => ['revision' => 3, 'reason' => 'Changed my mind']],
            function (Process $worker) use ($client, $tokens, $claim) {
                Persona::lockActiveAccounts($client->getKey());
                $this->startBlockedRequest($worker);
                $this->withToken($tokens[0])->postJson("$claim/accept", ['revision' => 3])->assertOk()
                    ->assertJsonPath('claim.balance_cents', 820);
            }, 409);
        $this->assertDatabaseCount('pretenzija', 1);
        $this->assertSame(1, DB::table('pretenzijas_darbiba')->where('event', 'completed')->count());
    }

    private function assertConcurrentInspection(int $id, array $tokens, bool $return = false): void
    {
        $base = "/api/rezervacijas/$id/".($return ? 'atdosana' : 'nodosana');
        $prefix = $return ? 'atdosanas' : 'nodosanas';
        $submit = ['action' => 'submit', 'revision' => 0, 'early' => true, 'fields' => [
            'location' => 'Rīga', 'body' => 'OK', 'interior' => 'OK', 'wheels' => 'OK', 'cleanliness' => 'OK',
            'damage' => 'Nav', 'faults' => 'Nav', 'keys' => 1, 'documents' => 'yes', 'firstAid' => 'yes',
            'extinguisher' => 'yes', 'triangle' => 'yes',
        ]];
        if ($return) {
            $receive = ['action' => 'receive', 'revision' => 0];
            $this->assertConcurrentRequest(['method' => 'POST', 'path' => $base, 'token' => $tokens[1], 'body' => $receive],
                function (Process $worker) use ($id, $base, $receive, $tokens) {
                    Persona::lockForUpdate()->findOrFail(\App\Models\NomasLigums::findOrFail($id)->iznomatajs_id);
                    $this->startBlockedRequest($worker);
                    $this->withToken($tokens[1])->postJson($base, $receive)->assertOk();
                }, 409);
            $this->assertSame(1, DB::table('atdosanas_darbiba')->where('notikums', 'receive')->count());
            unset($submit['early']);
            $submit['revision']++;
        }
        $request = ['method' => 'POST', 'path' => $base, 'token' => $tokens[1], 'body' => $submit];
        $this->assertConcurrentRequest($request, function (Process $worker) use ($id, $base, $submit, $tokens) {
            Persona::lockForUpdate()->findOrFail(\App\Models\NomasLigums::findOrFail($id)->iznomatajs_id);
            $this->startBlockedRequest($worker);
            $this->withToken($tokens[1])->postJson($base, $submit)->assertOk();
        }, 409);
        $this->assertDatabaseCount($prefix.'_akts', 1);
        Auth::forgetGuards();
        $approve = ['action' => 'approve', 'fields' => [], 'revision' => $submit['revision'] + 1];
        $this->withToken($tokens[0])->postJson($base, $approve + ($return ? [] : ['early' => true]))->assertOk();
        $paths = [];
        foreach ($tokens as $token) {
            Auth::forgetGuards();
            $review = $this->withToken($token)->getJson("$base/review")->assertOk()->json('review.token');
            $session = $this->postJson("$base/paraksti/sessions", [
                'method' => 'smart_id', 'consent' => true, 'review' => $review,
            ])->assertOk()->json('session.id');
            $paths[] = "$base/paraksti/sessions/$session";
        }
        $request = ['method' => 'POST', 'path' => $paths[1], 'token' => $tokens[1], 'body' => ['action' => 'confirm']];
        $this->assertConcurrentRequest($request, function (Process $worker) use ($paths, $tokens) {
            \App\Models\Transportlidzeklis::lockForUpdate()->sole();
            $this->startBlockedRequest($worker);
            $this->withToken($tokens[0])->postJson($paths[0], ['action' => 'confirm'])->assertOk();
        }, 200);
        $this->assertDatabaseCount('parakstits_dokuments', $return ? 3 : 2);
        $this->assertDatabaseCount($prefix.'_versija', 1);
        $this->getJson($base)->assertJsonPath('status', 'completed');
        $this->getJson("$base/paraksti/pdf")->assertOk();
    }

    private function assertConcurrentRequest(array $request, \Closure $whileBlocked, int $status): void
    {
        $worker = $this->worker($request, ['APP_ENV' => 'testing', 'APP_KEY' => config('app.key'),
            'EASYRENT_DEMO_MODE' => config('identity.mode') === 'demo' || config('signing.mode') === 'demo' ? 'true' : 'false',
            'HANDOVER_EARLY_MINUTES' => config('signing.early_minutes'), 'MAIL_MAILER' => 'array']);
        try {
            DB::transaction(fn () => $whileBlocked($worker));
            $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
            $this->assertStringContainsString('STATUS='.$status, $worker->getOutput());
        } finally {
            $worker->stop(0);
        }
    }

    private function reachedLock(Process $worker): bool
    {
        // On Windows isRunning() can read the signal before waitUntil's callback.
        $deadline = microtime(true) + 10;
        while ($worker->isRunning() && microtime(true) < $deadline) {
            if (str_contains($worker->getOutput(), 'WAITING')) {
                return true;
            }
            usleep(10000);
        }

        return false;
    }

    private function startBlockedRequest(Process $worker): void
    {
        $worker->start();
        $this->assertTrue($this->reachedLock($worker),
            $worker->getErrorOutput().$worker->getOutput());
        $this->assertTrue($worker->isRunning());
        Auth::forgetGuards();
    }

    private function migrateDisposableDatabase(): void
    {
        if (getenv('EASYRENT_TEST_MYSQL_RACE') !== '1') {
            $this->markTestSkipped('Requires an empty, local and disposable MySQL/MariaDB database.');
        }

        $connection = DB::connection();
        $this->assertContains($connection->getDriverName(), ['mysql', 'mariadb']);
        $this->assertContains($connection->getConfig('host'), ['127.0.0.1', 'localhost']);
        $this->assertMatchesRegularExpression('/^easyrent_qa_[a-z0-9_]+$/D', $connection->getDatabaseName());
        $this->assertSame([], Schema::getTables($connection->getDatabaseName()), 'Use a new empty database for the race test.');
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
    }

    private function assertRace(string $role, bool $deleteFirst): void
    {
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        // The targeted account is created first, so it is the first lock for both requests.
        $target = $this->account($role);
        $other = $this->account($role === 'klients' ? 'pakalpojumu_sniedzejs' : 'klients');
        [$client, $provider] = $role === 'klients' ? [$target, $other] : [$other, $target];
        $client->klients()->create([]);
        $type = TransportliedzieklsVeids::create(['nosaukums' => uniqid('Auto-'), 'tips' => 'auto']);
        $vehicle = $provider->pakalpojumuSniedzejs()->create([])->transportlidzekli()->create([
            'veids_id' => $type->getKey(), 'marka' => 'BMW', 'modelis' => '320d',
            'dienas_nomas_cena' => 40, 'adrese' => 'Rīga', 'statuss' => 'pieejams',
            'registracijas_numurs' => uniqid('QA-'),
        ]);
        $delete = [
            'method' => 'DELETE',
            'path' => '/api/profile/me',
            'token' => $target->createToken('deletion')->plainTextToken,
            'body' => ['confirmation' => 'DZĒST', 'password' => self::PASSWORD],
        ];
        $book = [
            'method' => 'POST',
            'path' => '/api/rezervacijas',
            'token' => $client->createToken('booking')->plainTextToken,
            'body' => [
                'transportlidzeklis_id' => $vehicle->getKey(),
                'sakuma_laiks' => now()->addDay()->toISOString(),
                'beigu_laiks' => now()->addDays(2)->toISOString(),
            ],
        ];
        Auth::forgetGuards();
        $book['body'] = $this->quoted($book['body'], ['Authorization' => 'Bearer '.$book['token']]);
        [$first, $second] = $deleteFirst ? [$delete, $book] : [$book, $delete];
        $worker = $this->worker($second, ['APP_KEY' => config('app.key'), 'APP_ENV' => 'testing']);

        try {
            DB::transaction(function () use ($target, $worker, $first, $deleteFirst) {
                Persona::lockActiveAccounts($target->getKey());
                $worker->start();
                $reachedLock = $this->reachedLock($worker);
                $this->assertTrue($reachedLock, $worker->getErrorOutput().$worker->getOutput());
                $this->assertTrue($worker->isRunning(), 'The second request is expected to wait for the first transaction.');

                Auth::forgetGuards();
                $this->withToken($first['token'])->json($first['method'], $first['path'], $first['body'])
                    ->assertStatus($deleteFirst ? 204 : 201);
            });

            $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
            $this->assertStringContainsString('STATUS=409', $worker->getOutput());
            $this->assertSame($deleteFirst ? 0 : 1, $vehicle->rezervacijas()->count());
            $this->assertSame($deleteFirst, Persona::find($target->getKey()) === null);
        } finally {
            $worker->stop(0);
        }
    }

    private function account(string $role): Persona
    {
        return Persona::forceCreate([
            'epasts' => uniqid('qa-').'@example.test',
            'parole' => Hash::make(self::PASSWORD), 'loma' => $role,
            'email_verified_at' => now(),
        ]);
    }

    private function worker(array $request, array $env = []): Process
    {
        $script = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
            $kernel->bootstrap();
            $data = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
            Illuminate\Support\Facades\DB::connection()->beforeExecuting(function ($sql) use ($data) {
                $accountLock = str_contains($sql, 'from `persona`') && str_ends_with($sql, 'for update');
                $vehicleWrite = ($data['wait_for_vehicle'] ?? false) && str_starts_with($sql, 'update `transportlidzeklis`');
                $expiry = isset($data['expire_at']) && str_starts_with($sql, 'update `rezervacija`');
                if ($accountLock || $vehicleWrite || $expiry) {
                    echo "WAITING\n";
                    flush();
                }
            });
            if (isset($data['expire_at'])) {
                Illuminate\Support\Carbon::setTestNow($data['expire_at']);
                echo 'STATUS='.App\Models\Rezervacija::expireDue();
                exit;
            }
            $server = [
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => 'application/json',
            ];
            if (isset($data['token'])) {
                $server['HTTP_AUTHORIZATION'] = 'Bearer '.$data['token'];
            }
            if (isset($data['referer'])) {
                $server['HTTP_REFERER'] = $data['referer'];
            }
            if ($data['photo_upload'] ?? false) {
                $server['CONTENT_TYPE'] = 'multipart/form-data';
                $request = Illuminate\Http\Request::create($data['path'], $data['method'],
                    files: ['photos' => [Tests\Fixtures\VehicleImages::file()]], server: $server);
            } else {
                $request = Illuminate\Http\Request::create($data['path'], $data['method'],
                    cookies: $data['cookies'] ?? [], server: $server, content: json_encode($data['body'], JSON_THROW_ON_ERROR));
            }
            $response = $kernel->handle($request);
            $kernel->terminate($request, $response);
            echo 'STATUS='.$response->getStatusCode()."\n".$response->getContent();
            PHP;

        return new Process([PHP_BINARY, '-r', $script, json_encode($request, JSON_THROW_ON_ERROR)], base_path(), $env, timeout: 15);
    }
}
