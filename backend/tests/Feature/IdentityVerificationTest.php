<?php

namespace Tests\Feature;

use App\Identity\IdentityVerification;
use App\Models\Persona;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class IdentityVerificationTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/profile/identity';

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.mode' => 'demo']);
    }

    private function account(string $role = 'klients'): Persona
    {
        return Persona::forceCreate([
            'loma' => $role, 'epasts' => uniqid().'@example.test', 'email_verified_at' => now(),
            'parole' => Hash::make('Password123!'),
        ]);
    }

    private function start(string $method = 'smart_id'): string
    {
        $response = $this->postJson(self::URL.'/sessions', ['method' => $method])
            ->assertCreated()->assertJsonPath('status', 'pending')->assertJsonPath('is_demo', true);
        $this->assertMatchesRegularExpression($method === 'eid' ? '/^DEMO-[0-9A-F]{8}$/' : '/^\d{4}$/', $response->json('challenge'));
        $id = $response->json('session_id');
        $this->getJson(self::URL)->assertJsonPath('session_id', $id)->assertJsonPath('challenge', $response->json('challenge'));

        return self::URL."/sessions/$id/decision";
    }

    public function test_both_roles_can_verify_and_login_again_without_exposing_session_data(): void
    {
        foreach (['klients', 'pakalpojumu_sniedzejs'] as $role) {
            $user = $this->account($role);
            Sanctum::actingAs($user);
            $url = $this->start();
            $this->postJson($url, ['action' => 'confirm'])->assertOk()->assertJsonPath('status', 'verified')
                ->assertJsonMissingPath('challenge')->assertJsonMissingPath('session_id');
            $this->assertTrue(IdentityVerification::verified($user));
            $this->postJson($url, ['action' => 'confirm'])->assertConflict();
            $this->postJson(self::URL.'/sessions', ['method' => 'eid'])->assertConflict();
            Auth::forgetGuards();
            $this->postJson('/api/auth/login', ['email' => $user->epasts, 'password' => 'Password123!'])
                ->assertOk()->assertJsonPath('persona.identity.status', 'verified')->assertJsonPath('persona.identity.is_demo', true);
        }
    }

    public function test_only_owner_can_act_and_only_while_pending(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $user = $this->account();
        $other = $this->account();
        Sanctum::actingAs($user);
        $this->postJson(self::URL.'/sessions', ['method' => 'eid', 'persona_id' => $other->getKey()])->assertUnprocessable();
        $url = $this->start('eid');
        $this->postJson(self::URL.'/sessions', ['method' => 'smart_id'])->assertConflict();
        $this->postJson($url, ['action' => 'confirm', 'status' => 'verified'])->assertUnprocessable();
        $this->postJson($url, ['action' => 'verified'])->assertUnprocessable();
        $this->postJson($url, ['action' => 'reject'])->assertUnprocessable();
        Sanctum::actingAs($other);
        $this->postJson($url, ['action' => 'confirm'])->assertNotFound();
        $this->getJson(self::URL)->assertJsonPath('status', 'unverified');
        Sanctum::actingAs($user);
        $this->travel(121)->seconds();
        $this->postJson($url, ['action' => 'confirm'])->assertConflict();
        $this->assertDatabaseHas('identitates_verifikacija', ['failure_reason' => 'expired', 'verified_at' => null]);
        $this->postJson($this->start('eid'), ['action' => 'confirm'])->assertOk()->assertJsonPath('status', 'verified');
        $this->postJson($url, ['action' => 'confirm'])->assertNotFound();
    }

    public function test_demo_cannot_be_enabled_by_request_or_reused_outside_demo(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $url = $this->start();
        $this->postJson($url, ['action' => 'confirm'])->assertOk();
        foreach (['off', 'real', 'invalid', null] as $mode) {
            config(['identity.mode' => $mode]);
            $this->getJson(self::URL.'?mode=demo')->assertNotFound();
            $this->postJson(self::URL.'/sessions', ['method' => 'smart_id', 'mode' => 'demo'])->assertNotFound();
            $this->postJson($url, ['action' => 'confirm'])->assertNotFound();
            $this->assertFalse(IdentityVerification::verified($user));
            $this->assertArrayNotHasKey('identity', $user->profileData());
        }
    }

    public function test_expiration_at_deadline_is_immediate_and_cleanup_is_idempotent(): void
    {
        $this->freezeSecond();
        $user = $this->account();
        Sanctum::actingAs($user);
        $url = $this->start();
        $this->travel(120)->seconds();
        $this->assertSame('failed', $user->profileData()['identity']['status']);
        $this->assertSame(1, \App\Models\IdentitatesVerifikacija::expireDue());
        $this->assertSame(0, \App\Models\IdentitatesVerifikacija::expireDue());
        $this->postJson($url, ['action' => 'confirm'])->assertConflict();
        $this->getJson(self::URL)->assertJsonPath('failure_reason', 'expired')->assertJsonMissingPath('challenge');
    }

    public function test_failed_attempts_and_admin_filter_always_use_latest_summary(): void
    {
        $user = $this->account();
        $admin = $this->account('administrators');
        foreach (['reject' => 'rejected', 'cancel' => 'cancelled', 'simulate_error' => 'error'] as $action => $reason) {
            Sanctum::actingAs($user);
            $url = $this->start();
            $this->postJson($url, compact('action'))->assertOk()->assertJsonPath('failure_reason', $reason);
            $this->postJson($url, ['action' => 'confirm'])->assertConflict();
        }
        Sanctum::actingAs($admin);
        $this->postJson(self::URL.'/sessions', ['method' => 'eid'])->assertForbidden();
        $this->getJson('/api/admin/users?identity=failed')->assertOk()->assertJsonPath('total', 1);
        Sanctum::actingAs($user);
        $url = $this->start('eid');
        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/users?identity=pending')->assertJsonPath('total', 1)
            ->assertJsonMissingPath('data.0.identity.challenge')->assertJsonMissingPath('data.0.identity.session_id');
        $this->getJson('/api/admin/users?identity=failed')->assertJsonPath('total', 0);
        Sanctum::actingAs($user);
        $this->postJson($url, ['action' => 'confirm'])->assertOk();
        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/users?identity=verified')->assertJsonPath('total', 1);
        $identity = $this->getJson('/api/admin/users/'.$user->getKey())->assertOk()->json('user.identity');
        $this->assertEqualsCanonicalizing(['method', 'status', 'is_demo', 'verified_at'], array_keys($identity));
        $this->assertSame('eid', $identity['method']);
        $this->assertNotNull($identity['verified_at']);
    }
}
