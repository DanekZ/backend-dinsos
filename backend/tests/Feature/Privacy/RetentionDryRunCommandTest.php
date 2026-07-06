<?php

use App\Enums\ImportJenis;
use App\Enums\ImportStatus;
use App\Models\BansosDisbursement;
use App\Models\BansosProgram;
use App\Models\Household;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Individual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

function retentionImportBatch(): ImportBatch
{
    return ImportBatch::create([
        'file' => 'retensi.csv',
        'jenis' => ImportJenis::Bansos,
        'status' => ImportStatus::Committed,
    ]);
}

function retentionHousehold(ImportBatch $batch): Household
{
    return Household::factory()->create([
        'source_import_id' => $batch->id,
        'alamat' => 'Jalan Retensi Rahasia',
    ]);
}

function retentionIndividual(ImportBatch $batch, Household $household): Individual
{
    return Individual::factory()->create([
        'household_id' => $household->id,
        'source_import_id' => $batch->id,
        'nik' => '6474010101900001',
    ]);
}

function retentionDisbursement(ImportBatch $batch, Household $household, Individual $individual): void
{
    BansosDisbursement::factory()->create([
        'program_id' => BansosProgram::factory(),
        'individual_id' => $individual->id,
        'household_id' => $household->id,
        'periode' => '2024-01',
        'source_import_id' => $batch->id,
    ]);
}

function retentionImportRow(ImportBatch $batch): void
{
    ImportRow::create([
        'import_id' => $batch->id,
        'row_no' => 1,
        'raw_json' => ['nik' => '6474010101900001'],
        'errors' => [],
        'is_valid' => true,
    ]);
}

function seedRetentionCandidates(): ImportBatch
{
    $batch = retentionImportBatch();
    $household = retentionHousehold($batch);
    $individual = retentionIndividual($batch, $household);
    retentionDisbursement($batch, $household, $individual);
    retentionImportRow($batch);

    return $batch;
}

it('requires explicit retention filters', function () {
    $exitCode = Artisan::call('dinsos:retention:dry-run');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('Isi --periode atau --source-import-id.');
});

it('rejects invalid retention periode format', function () {
    $exitCode = Artisan::call('dinsos:retention:dry-run', ['--periode' => '2024-13']);

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('Format --periode harus YYYY-MM.');
});

it('rejects invalid retention source import id', function () {
    $exitCode = Artisan::call('dinsos:retention:dry-run', ['--source-import-id' => 'abc']);

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('Format --source-import-id harus integer positif.');
});

it('reports retention candidates without deleting data or leaking PII', function () {
    $batch = seedRetentionCandidates();

    $exitCode = Artisan::call('dinsos:retention:dry-run', [
        '--periode' => '2024-01',
        '--source-import-id' => $batch->id,
    ]);

    expect($exitCode)->toBe(0)
        ->and(Artisan::output())->toContain('"dry_run": true')
        ->toContain('"households": 1')
        ->toContain('"individuals": 1')
        ->toContain('"disbursements": 1')
        ->toContain('"import_rows": 1')
        ->not->toContain('6474010101900001')
        ->not->toContain('Jalan Retensi Rahasia');
    $this->assertDatabaseHas('bansos_disbursements', ['source_import_id' => $batch->id]);
});
