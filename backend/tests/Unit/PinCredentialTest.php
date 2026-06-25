<?php

use App\Models\PinCredential;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

it('has the expected pin_credentials columns', function () {
    expect(Schema::hasTable('pin_credentials'))->toBeTrue();
    expect(Schema::hasColumns('pin_credentials', [
        'id', 'nik_hash', 'pin', 'failed_attempts', 'locked_until', 'created_at', 'updated_at',
    ]))->toBeTrue();
});

it('enforces a unique nik_hash', function () {
    PinCredential::create(['nik_hash' => 'hash-a', 'pin' => '123456']);

    expect(fn () => PinCredential::create(['nik_hash' => 'hash-a', 'pin' => '654321']))
        ->toThrow(Illuminate\Database\QueryException::class);
});

it('hashes the pin on write and never stores plaintext', function () {
    $cred = PinCredential::create(['nik_hash' => 'hash-b', 'pin' => '123456']);

    expect($cred->pin)->not->toBe('123456');
    expect(Hash::check('123456', $cred->pin))->toBeTrue();
});

it('defaults failed_attempts to zero and locked_until to null', function () {
    $cred = PinCredential::create(['nik_hash' => 'hash-c', 'pin' => '123456']);

    expect($cred->fresh()->failed_attempts)->toBe(0);
    expect($cred->fresh()->locked_until)->toBeNull();
});
