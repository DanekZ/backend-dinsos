<?php

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

function seedAccessReviewData(): void
{
    User::factory()->admin()->create(['nama' => 'Admin Rahasia', 'email' => 'admin-rahasia@example.test']);
    User::factory()->operator()->create();
    User::factory()->viewer()->inactive()->create();
    AuditLog::create([
        'actor_nik' => '6474010101900001',
        'action' => 'read',
        'entity' => 'individual',
        'before_json' => ['alamat' => 'Jalan Audit Rahasia'],
        'created_at' => '2026-01-02 00:00:00',
    ]);
    foreach (['6474 0101 0190 0001', '6474-0101-0190-0001', '6474.0101.0190.0001'] as $nik) {
        AuditLog::create([
            'action' => "read.$nik",
            'entity' => 'individual',
            'created_at' => '2026-01-03 00:00:00',
        ]);
    }
}

it('requires an explicit audit review start date', function () {
    $exitCode = Artisan::call('dinsos:audit-access:review');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('Isi --since=YYYY-MM-DD.');
});

it('rejects invalid audit review start date', function () {
    $exitCode = Artisan::call('dinsos:audit-access:review', ['--since' => '2026-02-31']);

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('Format --since harus YYYY-MM-DD.');
});

it('exports access review counts without PII plaintext', function () {
    seedAccessReviewData();

    $exitCode = Artisan::call('dinsos:audit-access:review', ['--since' => '2026-01-01']);

    expect($exitCode)->toBe(0)
        ->and(Artisan::output())->toContain('"admin": 1')
        ->toContain('"operator": 1')
        ->toContain('"inactive_staff": 1')
        ->toContain('"read": 1')
        ->toContain('"redacted_pii_action": 3')
        ->not->toContain('6474010101900001')
        ->not->toContain('6474 0101 0190 0001')
        ->not->toContain('6474-0101-0190-0001')
        ->not->toContain('6474.0101.0190.0001')
        ->not->toContain('Admin Rahasia')
        ->not->toContain('admin-rahasia@example.test')
        ->not->toContain('Jalan Audit Rahasia');
});
