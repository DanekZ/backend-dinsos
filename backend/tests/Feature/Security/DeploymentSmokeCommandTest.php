<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('fails deployment smoke when base url is invalid', function () {
    $exitCode = Artisan::call('dinsos:deployment:smoke', ['--base-url' => 'not-a-url-secret']);

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('SMOKE_BASE_URL')
        ->not->toContain('not-a-url-secret');
});

it('passes deployment smoke for local runtime checks', function () {
    config()->set('queue.default', 'database');
    config()->set('dinsos.import_disk', 'local');
    Http::fake(['*dinsos.example.test/up' => Http::response('', 200)]);
    Storage::fake('local');

    $exitCode = Artisan::call('dinsos:deployment:smoke', [
        '--base-url' => 'https://dinsos.example.test',
        '--storage-disk' => 'local',
    ]);

    expect($exitCode)->toBe(0)
        ->and(Artisan::output())->toContain('"ready": true')
        ->toContain('"scope": "current_app_runtime"')
        ->toContain('"name": "health"')
        ->toContain('"name": "database"')
        ->toContain('"name": "queue"')
        ->toContain('"name": "scheduler"')
        ->toContain('"name": "storage"')
        ->not->toContain('dinsos.example.test');
});
