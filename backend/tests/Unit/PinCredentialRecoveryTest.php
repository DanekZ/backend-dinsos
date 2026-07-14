<?php // backend/tests/Unit/PinCredentialRecoveryTest.php

use App\Models\PinCredential;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(RefreshDatabase::class);
uses(TestCase::class);

it('casts must_change to bool and temp_expires_at to a date, defaulting off', function () {
    $cred = PinCredential::create([
        'nik_hash' => 'hash-1',
        'pin' => '123456',
    ]);

    expect($cred->must_change)->toBeFalse()
        ->and($cred->temp_expires_at)->toBeNull();

    $cred->update(['must_change' => true, 'temp_expires_at' => now()->addHours(72)]);
    $fresh = $cred->fresh();

    expect($fresh->must_change)->toBeTrue()
        ->and($fresh->temp_expires_at)->toBeInstanceOf(\Illuminate\Support\Carbon::class);
});
