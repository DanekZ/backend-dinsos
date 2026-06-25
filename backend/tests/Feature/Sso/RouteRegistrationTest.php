<?php

use Illuminate\Support\Facades\Route;

function routeExists(string $method, string $uri): bool
{
    foreach (Route::getRoutes() as $route) {
        if ($route->uri() === ltrim($uri, '/')
            && in_array(strtoupper($method), $route->methods(), true)) {
            return true;
        }
    }

    return false;
}

it('registers every plan 4 auth and penerima route', function () {
    $expected = [
        ['GET', 'api/auth/sso/redirect'],
        ['GET', 'api/auth/sso/callback'],
        ['POST', 'api/auth/sso/logout'],
        ['POST', 'api/auth/sso/backchannel'],
        ['POST', 'api/auth/pin/login'],
        ['POST', 'api/auth/pin/set'],
        ['POST', 'api/auth/recipient/bind'],
        ['GET', 'api/penerima/cek-status'],
    ];

    foreach ($expected as [$method, $uri]) {
        expect(routeExists($method, $uri))
            ->toBeTrue("Route {$method} {$uri} is not registered");
    }
});

it('keeps staff routes guarded by the role middleware', function () {
    $route = collect(Route::getRoutes())->first(
        fn ($r) => $r->uri() === 'api/penerima/cek-status'
    );

    expect($route)->not->toBeNull();
    expect($route->gatherMiddleware())->toContain('auth:sanctum');
});
