<?php

use App\Models\RecipientCheckLog;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('dapat mencatat pengecekan penerima yang gagal', function () {
    $log = RecipientCheckLog::create([
        'nik_hash' => str_repeat('a', 64),
        'sso_sub' => 'sub-123',
        'ip' => '127.0.0.1',
        'success' => false,
        'created_at' => now(),
    ]);

    expect($log->exists)->toBeTrue();

    $fresh = RecipientCheckLog::find($log->id);
    expect($fresh->success)->toBeFalse();
    expect($fresh->success)->toBeBool();
    expect($fresh->nik_hash)->toBe(str_repeat('a', 64));
    expect($fresh->created_at)->not->toBeNull();
});
