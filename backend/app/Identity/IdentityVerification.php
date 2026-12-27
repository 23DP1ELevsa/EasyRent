<?php

namespace App\Identity;

use App\Models\IdentitatesVerifikacija as Verification;
use App\Models\Persona;
use App\Support\AccountRestrictions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class IdentityVerification
{
    public static function demoEnabled(): bool
    {
        return app()->environment('local', 'testing', 'staging') && config('identity.mode') === 'demo';
    }

    public static function available(Persona $user): bool
    {
        return self::demoEnabled() && $user->profile_completed && $user->hasVerifiedEmail()
            && in_array($user->loma, ['klients', 'pakalpojumu_sniedzejs'], true);
    }

    public static function verified(Persona $user): bool
    {
        return self::available($user) && $user->identity()->whereNotNull('verified_at')->where('statuss', 'verified')->exists();
    }

    public static function hasDemoOnlyVerification(Persona $user): bool
    {
        $verified = Verification::where('persona_id', $user->getKey())
            ->where('statuss', 'verified')->whereNotNull('verified_at');

        return (clone $verified)->where('is_demo', true)->exists()
            && ! $verified->where('is_demo', false)->exists();
    }

    public static function publicStatus(Persona $user): string
    {
        $verified = Verification::where('persona_id', $user->getKey())->where('is_demo', false)
            ->where('statuss', 'verified')->whereNotNull('verified_at')->exists();

        return $verified ? 'verified' : (self::verified($user) ? 'demo' : 'unverified');
    }

    private function provider(string $method): IdentityProvider
    {
        abort_unless(self::demoEnabled(), 404);

        return match ($method) {
            'smart_id' => new DemoSmartId(),
            'eid' => new DemoEid(),
            default => abort(422),
        };
    }

    private function latest(Persona $user, bool $lock = false): ?Verification
    {
        abort_unless(self::demoEnabled(), 404);
        abort_unless(self::available($user), 403);

        return Verification::where('persona_id', $user->getKey())->where('is_demo', true)
            ->when($lock, fn ($query) => $query->lockForUpdate())->latest('verifikacija_id')->first();
    }

    public function current(Persona $user): ?Verification
    {
        $session = $this->latest($user);
        if ($session?->expired()) {
            return DB::transaction(fn () => $this->lockCurrent($user));
        }

        return $session;
    }

    // Serialize starts and decisions on the account even before its first session exists.
    private function lockCurrent(Persona $user): ?Verification
    {
        $account = Persona::whereKey($user->getKey())->lockForUpdate()->firstOrFail();
        AccountRestrictions::assertCurrent($user, $account);
        AccountRestrictions::assertUnblocked($account);
        $session = $this->latest($account, lock: true);
        if ($session?->expired()) {
            $this->finish($session, VerificationOutcome::Expired);
        }

        return $session;
    }

    public function start(Persona $user, string $method): Verification
    {
        $provider = $this->provider($method);

        return DB::transaction(function () use ($user, $provider, $method) {
            $current = $this->lockCurrent($user);
            abort_if($current && $current->statuss !== 'failed', 409);

            $id = (string) Str::uuid();

            return Verification::forceCreate([
                'persona_id' => $user->getKey(),
                'session_id' => $id,
                'is_demo' => true,
                'method' => $method,
                'statuss' => 'pending',
                'challenge' => $provider->begin($user->getKey(), $id),
                'expires_at' => now()->addMinutes(2)->startOfSecond(),
            ]);
        });
    }

    public function decide(Persona $user, string $id, string $action): Verification
    {
        $result = DB::transaction(function () use ($user, $id, $action) {
            $session = $this->lockCurrent($user);
            abort_unless($session && $session->session_id === $id, 404);
            if ($session->statuss !== 'pending') {
                return null;
            }

            $outcome = $this->provider($session->method)->resolve($session, $action);
            if ($session->expired()) {
                $this->finish($session, VerificationOutcome::Expired);

                return null;
            }

            return $this->finish($session, $outcome);
        });
        // Commit a timeout before reporting the conflict.
        abort_if($result === null, 409);

        return $result;
    }

    private function finish(Verification $session, VerificationOutcome $outcome): Verification
    {
        $verified = $outcome === VerificationOutcome::Verified;
        $session->statuss = $verified ? 'verified' : 'failed';
        $session->verified_at = $verified ? now() : null;
        $session->failure_reason = $verified ? null : $outcome->value;
        $session->challenge = null;
        $session->save();

        return $session;
    }
}
