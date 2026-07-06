<?php

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\DataRightRequest;
use App\Models\User;
use App\Support\Pii\NikHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

function dataRightPenerima(string $nik = '6474010101900001'): User
{
    $user = User::factory()->create(['role' => UserRole::penerima]);

    DB::table('recipient_links')->insert([
        'user_id' => $user->id,
        'sso_sub' => null,
        'nik_hash' => NikHasher::hash($nik),
        'linked_via' => 'manual',
        'verified_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $user;
}

function correctionDataRightRequest(User $user, string $nikHash): DataRightRequest
{
    return DataRightRequest::create([
        'user_id' => $user->id,
        'nik_hash' => $nikHash,
        'type' => 'correction',
        'field' => 'desil',
        'message' => 'Mohon dicek.',
    ]);
}

function resolveDataRightRequest(User $staff, DataRightRequest $dataRight)
{
    return actingAs($staff, 'sanctum')->putJson("/api/staff/data-right-requests/{$dataRight->id}", [
        'status' => 'resolved',
        'staff_note' => 'Sudah ditindaklanjuti.',
    ]);
}

it('lets a linked recipient create a correction request without storing plaintext notes', function (): void {
    $user = dataRightPenerima();

    $response = actingAs($user, 'sanctum')->postJson('/api/penerima/data-right-requests', [
        'type' => 'correction',
        'field' => 'difabel',
        'message' => 'Mohon koreksi status difabel saya.',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.status', 'submitted')
        ->assertJsonPath('data.type', 'correction')
        ->assertJsonMissingPath('data.user_id')
        ->assertJsonMissingPath('data.resolved_by');

    $raw = DB::table('data_right_requests')->first();
    expect($raw->message)->not->toContain('Mohon koreksi');
    expect(DataRightRequest::first()->message)->toBe('Mohon koreksi status difabel saya.');
});

it('rejects recipient data-right notes containing full NIK or KK numbers', function (string $message): void {
    $user = dataRightPenerima();

    actingAs($user, 'sanctum')->postJson('/api/penerima/data-right-requests', [
        'type' => 'correction',
        'field' => 'profil',
        'message' => $message,
    ])->assertUnprocessable();
})->with([
    'plain' => 'NIK saya 6474010101900001',
    'spaced' => 'NIK saya 6474 0101 0190 0001',
    'dashed' => 'No KK saya 6474-0101-0190-0001',
]);

it('rejects staff data-right notes containing separated NIK or KK numbers', function (): void {
    $staff = User::factory()->operator()->create();
    $dataRight = correctionDataRightRequest(dataRightPenerima(), 'hash');

    actingAs($staff, 'sanctum')->putJson("/api/staff/data-right-requests/{$dataRight->id}", [
        'status' => 'resolved',
        'staff_note' => 'NIK 6474 0101 0190 0001',
    ])->assertUnprocessable();
});

it('requires a verified recipient link before submitting data-right requests', function (): void {
    $user = User::factory()->create(['role' => UserRole::penerima]);

    actingAs($user, 'sanctum')->postJson('/api/penerima/data-right-requests', [
        'type' => 'access',
        'field' => 'profil',
        'message' => 'Saya ingin cek data saya.',
    ])->assertStatus(409);
});

it('lists only the authenticated recipient data-right requests', function (): void {
    $userA = dataRightPenerima('6474010101900001');
    $userB = dataRightPenerima('6474010101900002');
    DataRightRequest::create(['user_id' => $userA->id, 'nik_hash' => 'a', 'type' => 'access', 'field' => 'profil', 'message' => 'A']);
    DataRightRequest::create(['user_id' => $userB->id, 'nik_hash' => 'b', 'type' => 'access', 'field' => 'profil', 'message' => 'B']);

    actingAs($userA, 'sanctum')
        ->getJson('/api/penerima/data-right-requests')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.message', 'A');
});

it('lets staff review and resolve data-right requests without leaking notes into audit', function (): void {
    $requester = dataRightPenerima();
    $staff = User::factory()->operator()->create();
    $nikHash = NikHasher::hash('6474010101900001');
    $dataRight = correctionDataRightRequest($requester, $nikHash);
    $response = resolveDataRightRequest($staff, $dataRight);

    $response->assertOk()
        ->assertJsonPath('data.status', 'resolved')
        ->assertJsonMissingPath('data.user_id')
        ->assertJsonMissingPath('data.resolved_by');

    $audit = AuditLog::where('entity', 'data_right_request')->latest('id')->first();
    expect($response->getContent())->not->toContain($nikHash);
    expect(json_encode($audit->after_json))->not->toContain('Sudah ditindaklanjuti');
    expect($dataRight->fresh()->resolved_by)->toBe($staff->id);
});

it('filters staff data-right queue by status and type', function (): void {
    $staff = User::factory()->viewer()->create();
    $requester = dataRightPenerima();
    DataRightRequest::create(['user_id' => $requester->id, 'nik_hash' => 'a', 'type' => 'access', 'field' => 'profil', 'message' => 'A']);
    DataRightRequest::create(['user_id' => $requester->id, 'nik_hash' => 'b', 'type' => 'correction', 'field' => 'desil', 'message' => 'B', 'status' => 'resolved']);
    DataRightRequest::create(['user_id' => $requester->id, 'nik_hash' => 'c', 'type' => 'objection', 'field' => 'bansos', 'message' => 'C', 'status' => 'resolved']);

    $response = actingAs($staff, 'sanctum')->getJson('/api/staff/data-right-requests?status=resolved&type=correction&per_page=1');

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.message', 'B')
        ->assertJsonPath('meta.per_page', 1);
});

it('rejects invalid staff data-right queue filters', function (): void {
    $staff = User::factory()->viewer()->create();

    actingAs($staff, 'sanctum')
        ->getJson('/api/staff/data-right-requests?status=done&type=delete&per_page=101')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status', 'type', 'per_page']);
});

it('forbids viewer from resolving data-right requests', function (): void {
    $viewer = User::factory()->viewer()->create();
    $dataRight = DataRightRequest::create([
        'user_id' => dataRightPenerima()->id,
        'nik_hash' => 'hash',
        'type' => 'access',
        'field' => 'profil',
        'message' => 'Cek.',
    ]);

    actingAs($viewer, 'sanctum')
        ->putJson("/api/staff/data-right-requests/{$dataRight->id}", ['status' => 'resolved'])
        ->assertStatus(403);
});
