<?php

it('exposes the auth and api paths to cors', function () {
    $paths = config('cors.paths');

    expect($paths)->toContain('api/*');
    expect($paths)->toContain('api/auth/*');
});

it('allows the vite spa origin', function () {
    expect(config('cors.allowed_origins'))
        ->toContain('http://localhost:5173');
});

it('supports credentialed requests for the bff session', function () {
    expect(config('cors.supports_credentials'))->toBeTrue();
});
