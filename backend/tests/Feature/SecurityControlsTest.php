<?php

namespace Tests\Feature;

use App\Models\Persona;
use App\Signing\Signing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SecurityControlsTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_change_requires_the_current_password_and_revokes_other_credentials(): void
    {
        $person = Persona::forceCreate([
            'epasts' => 'client@example.test', 'loma' => 'klients', 'email_verified_at' => now(),
            'parole' => Hash::make('OriginalPassword!'),
        ]);
        $current = $person->createToken('current')->plainTextToken;
        $other = $person->createToken('other')->plainTextToken;
        $url = '/api/profile/'.$person->getKey();
        $newPassword = ['password' => 'NewPassword!'];

        $this->putJson($url, $newPassword, ['Authorization' => 'Bearer '.$current])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        Auth::forgetGuards();
        $this->putJson($url, $newPassword + ['current_password' => 'WrongPassword!'], ['Authorization' => 'Bearer '.$current])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->assertTrue(Hash::check('OriginalPassword!', $person->fresh()->parole));

        Auth::forgetGuards();
        $this->putJson($url, ['password' => str_repeat('ä', 36).'A!', 'current_password' => 'OriginalPassword!'],
            ['Authorization' => 'Bearer '.$current])->assertUnprocessable()->assertJsonValidationErrors('password');
        Auth::forgetGuards();
        $this->putJson($url, $newPassword + ['current_password' => 'OriginalPassword!'], ['Authorization' => 'Bearer '.$current])
            ->assertOk()->assertJsonPath('persona.has_password', true)->assertJsonMissingPath('persona.parole');
        $this->assertTrue(Hash::check('NewPassword!', $person->fresh()->parole));
        $this->assertSame(1, (int) $person->fresh()->session_generation);

        Auth::forgetGuards();
        $this->getJson('/api/auth/me', ['Authorization' => 'Bearer '.$other])->assertUnauthorized();
        Auth::forgetGuards();
        $this->getJson('/api/auth/me', ['Authorization' => 'Bearer '.$current])->assertOk();
    }

    public function test_personal_access_tokens_expire(): void
    {
        config(['sanctum.expiration' => 60]);
        $person = Persona::forceCreate(['epasts' => 'client@example.test', 'loma' => 'klients', 'email_verified_at' => now()]);
        $token = $person->createToken('frontend')->plainTextToken;
        $this->getJson('/api/auth/me', ['Authorization' => 'Bearer '.$token])->assertOk();
        Auth::forgetGuards();
        $this->travel(61)->minutes();
        $this->getJson('/api/auth/me', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    }

    public function test_production_does_not_accept_demo_identity_or_signing(): void
    {
        $person = Persona::forceCreate(['epasts' => 'client@example.test', 'loma' => 'klients', 'email_verified_at' => now()]);
        $token = $person->createToken('frontend')->plainTextToken;
        config(['identity.mode' => 'demo', 'signing.mode' => 'demo']);
        $this->app->detectEnvironment(fn () => 'production');

        $headers = ['Authorization' => 'Bearer '.$token];
        $this->getJson('/api/profile/identity', $headers)->assertNotFound();
        $this->postJson('/api/profile/identity/sessions', ['method' => 'smart_id'], $headers)->assertNotFound();
        $this->postJson('/api/rezervacijas/1/ligums/paraksti/sessions', [], $headers)->assertNotFound();
        $this->assertFalse(Signing::enabled());
    }

    public function test_auth_responses_are_private_and_cors_only_allows_configured_origins(): void
    {
        $this->getJson('/api/auth/me', ['Origin' => 'https://other.example.test'])->assertUnauthorized()
            ->assertHeaderMissing('Access-Control-Allow-Origin')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'DENY');
        $this->options('/api/auth/login', [], ['Origin' => 'https://easyrent.vip', 'Access-Control-Request-Method' => 'POST'])
            ->assertNoContent()->assertHeader('Access-Control-Allow-Origin', 'https://easyrent.vip')
            ->assertHeaderMissing('Access-Control-Allow-Credentials');
    }
}
