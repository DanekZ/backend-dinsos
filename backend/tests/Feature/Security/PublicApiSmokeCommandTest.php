<?php

use App\Services\Hardening\PublicApiSmoke;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

function publicSmokeRouteUris(): array
{
    return collect(Route::getRoutes())
        ->filter(fn ($route) => in_array('GET', $route->methods(), true))
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/public/'))
        ->reject(fn ($route) => str_contains(implode('|', $route->gatherMiddleware()), 'captcha'))
        ->reject(fn ($route) => str_ends_with($route->uri(), '.pdf'))
        ->map(fn ($route) => '/'.$route->uri())
        ->values()
        ->all();
}

it('keeps public api smoke inventory synced with public json routes', function () {
    expect(app(PublicApiSmoke::class)->endpoints())->toEqualCanonicalizing(publicSmokeRouteUris());
});

it('fails public api smoke when options are invalid', function () {
    $exitCode = Artisan::call('dinsos:public-api:smoke', [
        '--base-url' => 'not-a-url',
        '--requests' => 0,
        '--max-ms' => 0,
        '--warmups' => -1,
    ]);

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('SMOKE_BASE_URL')
        ->toContain('SMOKE_REQUESTS')
        ->toContain('SMOKE_MAX_MS')
        ->toContain('SMOKE_WARMUPS');
});

it('fails public api smoke when an endpoint is unhealthy', function () {
    Http::fake(fn ($request) => Http::response([], str_contains($request->url(), '/difabel') ? 500 : 200));

    $exitCode = Artisan::call('dinsos:public-api:smoke', [
        '--base-url' => 'https://dinsos.example.test',
        '--requests' => 1,
    ]);

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('/api/public/difabel:STATUS')
        ->not->toContain('dinsos.example.test');
});

it('fails public api smoke when body misses the public data envelope', function () {
    Http::fake(fn ($request) => Http::response(
        str_contains($request->url(), '/dashboard') ? ['ok' => true] : ['data' => []],
        200,
    ));

    $exitCode = Artisan::call('dinsos:public-api:smoke', [
        '--base-url' => 'https://dinsos.example.test',
        '--requests' => 1,
    ]);

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('/api/public/dashboard:BODY_CONTRACT');
});

it('fails public api smoke when content type is not json', function () {
    Http::fake(fn ($request) => Http::response(
        json_encode(['data' => []]),
        200,
        str_contains($request->url(), '/dashboard') ? ['Content-Type' => 'text/html'] : [],
    ));

    $exitCode = Artisan::call('dinsos:public-api:smoke', [
        '--base-url' => 'https://dinsos.example.test',
        '--requests' => 1,
    ]);

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('/api/public/dashboard:CONTENT_TYPE');
});

it('fails public api smoke when body exposes pii without leaking body values', function () {
    Http::fake(fn ($request) => Http::response(
        str_contains($request->url(), '/dashboard')
            ? ['data' => ['nik' => '6474010101900001']]
            : ['data' => []],
        200,
    ));

    $exitCode = Artisan::call('dinsos:public-api:smoke', [
        '--base-url' => 'https://dinsos.example.test',
        '--requests' => 1,
    ]);

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('/api/public/dashboard:SENSITIVE_BODY')
        ->not->toContain('6474010101900001')
        ->not->toContain('nik');
});

it('passes public api smoke for public json endpoints', function () {
    Http::fake(['dinsos.example.test/*' => Http::response(['data' => []], 200)]);

    $exitCode = Artisan::call('dinsos:public-api:smoke', [
        '--base-url' => 'https://dinsos.example.test',
        '--requests' => 2,
    ]);

    expect($exitCode)->toBe(0)
        ->and(Http::recorded())->toHaveCount(12)
        ->and(Artisan::output())->toContain('"ready": true');
});

it('does not count warmup latency as public api smoke slowness', function () {
    $seenDashboard = false;
    Http::fake(function ($request) use (&$seenDashboard) {
        if (! $seenDashboard && str_contains($request->url(), '/dashboard')) {
            $seenDashboard = true;
            usleep(80000);
        }

        return Http::response(['data' => []], 200);
    });

    $exitCode = Artisan::call('dinsos:public-api:smoke', [
        '--base-url' => 'https://dinsos.example.test',
        '--max-ms' => 50,
    ]);

    expect($exitCode)->toBe(0)
        ->and(Artisan::output())->toContain('"ready": true');
});

it('still validates public api smoke warmup bodies', function () {
    $seenDashboard = false;
    Http::fake(function ($request) use (&$seenDashboard) {
        if (! $seenDashboard && str_contains($request->url(), '/dashboard')) {
            $seenDashboard = true;
            return Http::response(['data' => ['nik' => '6474010101900001']], 200);
        }

        return Http::response(['data' => []], 200);
    });

    $exitCode = Artisan::call('dinsos:public-api:smoke', [
        '--base-url' => 'https://dinsos.example.test',
    ]);

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('/api/public/dashboard:SENSITIVE_BODY')
        ->not->toContain('6474010101900001')
        ->not->toContain('nik');
});
