<?php

use App\Models\AuditLog;
use App\Support\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('mencatat baris audit dengan action, entity, dan payload sebagai array', function () {
    $before = ['status' => 'pending'];
    $after = ['status' => 'disalurkan'];

    $log = AuditLogger::record('update', 'BansosDisbursement', 42, $before, $after);

    expect($log)->toBeInstanceOf(AuditLog::class);
    expect($log->exists)->toBeTrue();
    expect($log->action)->toBe('update');
    expect($log->entity)->toBe('BansosDisbursement');
    expect($log->entity_id)->toBe(42);

    $fresh = AuditLog::find($log->id);
    expect($fresh->before_json)->toBe($before);
    expect($fresh->after_json)->toBe($after);
    expect($fresh->created_at)->not->toBeNull();
});
