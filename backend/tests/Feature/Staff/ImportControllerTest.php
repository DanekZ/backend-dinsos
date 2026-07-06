<?php

use App\Enums\ImportJenis;
use App\Enums\ImportStatus;
use App\Enums\UserRole;
use App\Jobs\CommitImportJob;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Kecamatan;
use App\Models\Kelurahan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

function bansosCsvFile(): UploadedFile
{
    $csv = "nik,nama,tgl_lahir,desil,kelurahan\n"
        ."1234567890123456,Budi Santoso,1990-01-01,3,Bontang Kuala\n"
        ."2234567890123456,Siti Aminah,1985-05-12,7,Bontang Kuala\n"
        ."999,Data Salah,1990-01-01,3,Bontang Kuala\n";

    return UploadedFile::fake()->createWithContent('bansos.csv', $csv);
}

function importMapping(): array
{
    return [
        'nik' => 'nik',
        'nama' => 'nama',
        'tgl_lahir' => 'tgl_lahir',
        'desil' => 'desil',
        'kelurahan' => 'kelurahan',
    ];
}

function seedKelurahan(): void
{
    $kec = Kecamatan::create(['nama' => 'Bontang Utara']);
    Kelurahan::create(['kecamatan_id' => $kec->id, 'nama' => 'Bontang Kuala']);
}

function seedCommittedRows(ImportBatch $batch): void
{
    ImportRow::create(['import_id' => $batch->id, 'row_no' => 1, 'raw_json' => ['nik' => '1234567890123456'], 'errors' => [], 'is_valid' => true]);
    ImportRow::create(['import_id' => $batch->id, 'row_no' => 2, 'raw_json' => ['nik' => '2234567890123456'], 'errors' => [], 'is_valid' => true]);
}

it('mengunggah file membuat ImportBatch status Uploaded dan menyimpan file', function () {
    Storage::fake('local');
    $operator = User::factory()->create(['role' => UserRole::operator]);

    $response = actingAs($operator, 'sanctum')->postJson('/api/staff/imports', [
        'file' => bansosCsvFile(),
        'jenis' => 'bansos',
        'mapping' => importMapping(),
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.jenis', 'bansos')
        ->assertJsonPath('data.status', 'uploaded')
        ->assertJsonPath('data.uploader_id', $operator->id);

    $batch = ImportBatch::firstOrFail();
    expect($batch->status)->toBe(ImportStatus::Uploaded)
        ->and($batch->jenis)->toBe(ImportJenis::Bansos);
    Storage::disk('local')->assertExists($batch->file);
});

it('menolak unggah file tanpa jenis dengan pesan Bahasa Indonesia', function () {
    Storage::fake('local');
    $operator = User::factory()->create(['role' => UserRole::operator]);

    $response = actingAs($operator, 'sanctum')->postJson('/api/staff/imports', [
        'file' => bansosCsvFile(),
    ]);

    $response->assertStatus(422)
        ->assertJsonPath('errors.jenis.0', 'Jenis impor wajib diisi.');
});

it('menolak unggah xlsx karena impor saat ini CSV-only', function () {
    Storage::fake('local');
    $operator = User::factory()->create(['role' => UserRole::operator]);
    $xlsx = UploadedFile::fake()->create('bansos.xlsx', 1, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $response = actingAs($operator, 'sanctum')->postJson('/api/staff/imports', [
        'file' => $xlsx,
        'jenis' => 'bansos',
        'mapping' => importMapping(),
    ]);

    $response->assertStatus(422)
        ->assertJsonPath('errors.file.0', 'Berkas impor harus berformat CSV.');
});

it('stage menghasilkan preview dengan hitungan 2 ok / 1 error', function () {
    Storage::fake('local');
    seedKelurahan();
    $operator = User::factory()->create(['role' => UserRole::operator]);

    $upload = actingAs($operator, 'sanctum')->postJson('/api/staff/imports', [
        'file' => bansosCsvFile(),
        'jenis' => 'bansos',
        'mapping' => importMapping(),
    ])->assertCreated();

    $batchId = $upload->json('data.id');

    $response = actingAs($operator, 'sanctum')
        ->postJson("/api/staff/imports/{$batchId}/stage");

    $response->assertOk()
        ->assertJsonPath('data.status', 'preview')
        ->assertJsonPath('data.total_rows', 3)
        ->assertJsonPath('data.ok_rows', 2)
        ->assertJsonPath('data.error_rows', 1);

    expect(ImportRow::where('import_id', $batchId)->count())->toBe(3);
});

it('stage membaca upload dan mapping dari disk import terkonfigurasi', function () {
    config(['dinsos.import_disk' => 'imports-test']);
    Storage::fake('imports-test');
    seedKelurahan();
    $operator = User::factory()->create(['role' => UserRole::operator]);

    $upload = actingAs($operator, 'sanctum')->postJson('/api/staff/imports', [
        'file' => bansosCsvFile(), 'jenis' => 'bansos', 'mapping' => importMapping(),
    ])->assertCreated();

    $batchId = $upload->json('data.id');
    $batch = ImportBatch::findOrFail($batchId);
    Storage::disk('imports-test')->assertExists($batch->file);
    Storage::disk('imports-test')->assertExists("imports/mappings/batch-{$batchId}.json");

    actingAs($operator, 'sanctum')->postJson("/api/staff/imports/{$batchId}/stage")
        ->assertOk()->assertJsonPath('data.total_rows', 3);
    expect(ImportRow::where('import_id', $batchId)->count())->toBe(3);
});

it('endpoint preview mengembalikan baris beserta error', function () {
    Storage::fake('local');
    seedKelurahan();
    $operator = User::factory()->create(['role' => UserRole::operator]);

    $batchId = actingAs($operator, 'sanctum')->postJson('/api/staff/imports', [
        'file' => bansosCsvFile(),
        'jenis' => 'bansos',
        'mapping' => importMapping(),
    ])->json('data.id');

    actingAs($operator, 'sanctum')->postJson("/api/staff/imports/{$batchId}/stage")->assertOk();

    $response = actingAs($operator, 'sanctum')->getJson("/api/staff/imports/{$batchId}");

    $response->assertOk()
        ->assertJsonPath('data.id', $batchId)
        ->assertJsonPath('data.error_rows', 1)
        ->assertJsonCount(3, 'rows.data');

    $errors = collect($response->json('rows.data'))->pluck('errors')->flatten()->all();
    expect($errors)->toContain('NIK harus 16 digit angka.');
});

it('list mengembalikan koleksi batch terpaginasi', function () {
    $viewer = User::factory()->create(['role' => UserRole::viewer]);
    ImportBatch::create([
        'file' => 'imports/a.csv', 'jenis' => ImportJenis::Bansos,
        'status' => ImportStatus::Uploaded, 'total_rows' => 0, 'ok_rows' => 0, 'error_rows' => 0,
    ]);
    ImportBatch::create([
        'file' => 'imports/b.csv', 'jenis' => ImportJenis::Desil,
        'status' => ImportStatus::Committed, 'total_rows' => 5, 'ok_rows' => 5, 'error_rows' => 0,
    ]);

    $response = actingAs($viewer, 'sanctum')->getJson('/api/staff/imports');

    $response->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonStructure(['data', 'links', 'meta']);
});

it('commit mengirim CommitImportJob ke antrian dan mengembalikan 202', function () {
    Queue::fake();
    seedKelurahan();
    $operator = User::factory()->create(['role' => UserRole::operator]);

    $batch = ImportBatch::create([
        'file' => 'imports/c.csv', 'jenis' => ImportJenis::Bansos,
        'status' => ImportStatus::Preview, 'total_rows' => 3, 'ok_rows' => 2, 'error_rows' => 1,
    ]);

    $response = actingAs($operator, 'sanctum')
        ->postJson("/api/staff/imports/{$batch->id}/commit");

    $response->assertAccepted()
        ->assertJsonPath('message', 'Commit impor sedang diproses.')
        ->assertJsonPath('data.id', $batch->id);

    Queue::assertPushed(CommitImportJob::class, function (CommitImportJob $job) use ($batch) {
        return $job->batch->id === $batch->id;
    });
});

it('mencatat audit import.upload saat unggah file', function () {
    Storage::fake('local');
    $operator = User::factory()->create(['role' => UserRole::operator]);

    actingAs($operator, 'sanctum')->postJson('/api/staff/imports', [
        'file' => bansosCsvFile(),
        'jenis' => 'bansos',
        'mapping' => importMapping(),
    ])->assertCreated();

    $this->assertDatabaseHas('audit_logs', [
        'action' => 'import.upload',
        'entity' => 'imports',
    ]);
});

it('mencatat audit import.stage saat stage', function () {
    Storage::fake('local');
    seedKelurahan();
    $operator = User::factory()->create(['role' => UserRole::operator]);

    $batchId = actingAs($operator, 'sanctum')->postJson('/api/staff/imports', [
        'file' => bansosCsvFile(),
        'jenis' => 'bansos',
        'mapping' => importMapping(),
    ])->json('data.id');

    actingAs($operator, 'sanctum')->postJson("/api/staff/imports/{$batchId}/stage")->assertOk();

    $this->assertDatabaseHas('audit_logs', [
        'action' => 'import.stage',
        'entity' => 'imports',
        'entity_id' => $batchId,
    ]);
});

it('viewer mendapat 403 saat mencoba mengunggah file', function () {
    Storage::fake('local');
    $viewer = User::factory()->create(['role' => UserRole::viewer]);

    actingAs($viewer, 'sanctum')->postJson('/api/staff/imports', [
        'file' => bansosCsvFile(),
        'jenis' => 'bansos',
        'mapping' => importMapping(),
    ])->assertForbidden();
});

it('viewer mendapat 403 saat mencoba commit', function () {
    $viewer = User::factory()->create(['role' => UserRole::viewer]);
    $batch = ImportBatch::create([
        'file' => 'imports/d.csv', 'jenis' => ImportJenis::Bansos,
        'status' => ImportStatus::Preview, 'total_rows' => 1, 'ok_rows' => 1, 'error_rows' => 0,
    ]);

    actingAs($viewer, 'sanctum')->postJson("/api/staff/imports/{$batch->id}/commit")
        ->assertForbidden();
});

it('menolak akses anonim ke daftar impor', function () {
    getJson('/api/staff/imports')->assertUnauthorized();
});

it('stage mengembalikan 422 dan tidak menghapus baris jika batch sudah Committed', function () {
    Storage::fake('local');
    $operator = User::factory()->create(['role' => UserRole::operator]);

    $batch = ImportBatch::create([
        'file' => 'imports/committed.csv',
        'jenis' => ImportJenis::Bansos,
        'status' => ImportStatus::Committed,
        'total_rows' => 2,
        'ok_rows' => 2,
        'error_rows' => 0,
    ]);

    seedCommittedRows($batch);
    $rowCountBefore = ImportRow::where('import_id', $batch->id)->count();

    $response = actingAs($operator, 'sanctum')
        ->postJson("/api/staff/imports/{$batch->id}/stage");

    $response->assertStatus(422)
        ->assertJsonPath('message', 'Batch impor tidak dapat di-stage pada status saat ini.');

    // Existing rows must NOT be deleted
    expect(ImportRow::where('import_id', $batch->id)->count())->toBe($rowCountBefore);
});

it('commit mengembalikan 422 jika batch masih berstatus Uploaded', function () {
    Queue::fake();
    $operator = User::factory()->create(['role' => UserRole::operator]);

    $batch = ImportBatch::create([
        'file' => 'imports/uploaded.csv',
        'jenis' => ImportJenis::Bansos,
        'status' => ImportStatus::Uploaded,
        'total_rows' => 0,
        'ok_rows' => 0,
        'error_rows' => 0,
    ]);

    $response = actingAs($operator, 'sanctum')
        ->postJson("/api/staff/imports/{$batch->id}/commit");

    $response->assertStatus(422)
        ->assertJsonPath('message', 'Batch impor harus dalam status preview sebelum dapat di-commit.');

    Queue::assertNotPushed(CommitImportJob::class);
});
