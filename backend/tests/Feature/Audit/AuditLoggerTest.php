<?php

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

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

it('menyimpan sso_sub sebagai actor_sub ketika pengguna terautentikasi memiliki sso_sub', function () {
    $user = User::create([
        'nama'    => 'Operator Uji',
        'email'   => 'operator.uji@example.test',
        'role'    => UserRole::operator,
        'sso_sub' => 'sub-uji-001',
        'aktif'   => true,
    ]);

    actingAs($user);

    $log = AuditLogger::record('test.action', 'individuals', 1, [], ['x' => 1]);

    expect($log->actor_sub)->toBe('sub-uji-001');
});
