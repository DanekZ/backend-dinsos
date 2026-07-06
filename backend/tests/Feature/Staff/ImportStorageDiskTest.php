<?php

use App\Enums\ImportStatus;
use App\Enums\UserRole;
use App\Models\ImportBatch;
use App\Models\Kecamatan;
use App\Models\Kelurahan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

function importDiskCsvFile(): UploadedFile
{
    $csv = "nik,nama,tgl_lahir,desil,kelurahan\n"
        ."1234567890123456,Budi Santoso,1990-01-01,3,Bontang Kuala\n"
        ."999,Data Salah,1990-01-01,3,Bontang Kuala\n";

    return UploadedFile::fake()->createWithContent('bansos.csv', $csv);
}

function importDiskMapping(): array
{
    return [
        'nik' => 'nik', 'nama' => 'nama', 'tgl_lahir' => 'tgl_lahir',
        'desil' => 'desil', 'kelurahan' => 'kelurahan',
    ];
}

function importDiskSeedKelurahan(): void
{
    $kecamatan = Kecamatan::create(['nama' => 'Bontang Utara']);
    Kelurahan::create(['kecamatan_id' => $kecamatan->id, 'nama' => 'Bontang Kuala']);
}

function assertImportDiskArtifacts(ImportBatch $batch, int $batchId): void
{
    expect($batch->status)->toBe(ImportStatus::Committed)
        ->and($batch->error_report)->not->toBeNull();
    Storage::disk('imports-test')->assertExists($batch->file);
    Storage::disk('imports-test')->assertExists("imports/mappings/batch-{$batchId}.json");
    Storage::disk('imports-test')->assertExists($batch->error_report);
    Storage::disk('local')->assertMissing($batch->file);
    Storage::disk('local')->assertMissing((string) $batch->error_report);
}

it('stores import upload mapping and commit report on configured disk', function (): void {
    config(['dinsos.import_disk' => 'imports-test', 'queue.default' => 'sync']);
    Storage::fake('imports-test');
    Storage::fake('local');
    importDiskSeedKelurahan();
    $operator = User::factory()->create(['role' => UserRole::operator]);

    $batchId = actingAs($operator, 'sanctum')->postJson('/api/staff/imports', [
        'file' => importDiskCsvFile(), 'jenis' => 'bansos', 'mapping' => importDiskMapping(),
    ])->assertCreated()->json('data.id');
    actingAs($operator, 'sanctum')->postJson("/api/staff/imports/{$batchId}/stage")->assertOk();
    actingAs($operator, 'sanctum')->postJson("/api/staff/imports/{$batchId}/commit")->assertAccepted();

    assertImportDiskArtifacts(ImportBatch::findOrFail($batchId), $batchId);
});
