<?php

namespace App\Providers;

use App\Models\Persona;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Password::defaults(fn () => Password::min(8)->mixedCase()->symbols());

        RateLimiter::for('rental-assistant', function (Request $request) {
            $limits = [Limit::perMinute(16)->by('ip:'.$request->ip())];
            if ($user = $request->user('sanctum')) {
                $limits[] = Limit::perMinute(8)->by('account:'.$user->getKey());
            }

            return $limits;
        });
        RateLimiter::for('reservation-holds', fn (Request $request) => [
            Limit::perMinute(8)->by('client:'.$request->user()->getKey()),
            Limit::perMinute(60)->by('ip:'.$request->ip()),
        ]);
        RateLimiter::for('password-login', function (Request $request) {
            $limits = [Limit::perMinutes(10, 50)->by('ip:'.$request->ip())];
            $email = $request->input('email');
            if (is_string($email) && strlen($email) <= 255) {
                $key = hash_hmac('sha256', Persona::normalizeEmail($email), config('app.key'));
                $limits[] = Limit::perMinutes(10, 30)->by('account:'.$key);
            }

            return $limits;
        });
        RateLimiter::for('password-reset-request', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('password-reset-submit', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('email-verification-confirm', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('email-verification-resend', fn (Request $request) => [
            Limit::perMinute(5)->by('minute:'.$request->ip()),
            Limit::perHour(30)->by('hour:'.$request->ip()),
        ]);
    }
}
