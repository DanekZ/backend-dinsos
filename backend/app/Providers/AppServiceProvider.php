<?php

namespace App\Providers;

use App\Support\Pii\NikHasher;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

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
        Sanctum::authenticateAccessTokensUsing(function ($accessToken, bool $isValid) {
            if (! $isValid) {
                return false;
            }

            return (bool) ($accessToken->tokenable?->aktif ?? false);
        });

        RateLimiter::for('pin-login', function (Request $request) {
            return [
                Limit::perMinute(10)->by($request->ip()),
                // Peppered HMAC (same as NikHasher), not unsalted sha1: the raw
                // NIK space is small enough to brute-force from a leaked limiter
                // bucket, so never store a reversible digest of a citizen's NIK.
                Limit::perMinute(5)->by('nik:'.NikHasher::hash((string) $request->input('nik'))),
            ];
        });
    }
}
