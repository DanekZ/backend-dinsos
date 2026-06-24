<?php

use App\Enums\BansosJenis;
use App\Enums\DisbursementStatus;
use App\Enums\SumberDana;
use App\Models\BansosDisbursement;
use App\Models\BansosProgram;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('casts program jenis and sumber_dana to enums and aktif to bool', function () {
    $program = BansosProgram::factory()->create([
        'jenis' => BansosJenis::Pkh,
        'sumber_dana' => SumberDana::Apbn,
        'aktif' => true,
    ]);

    $fresh = $program->fresh();

    expect($fresh->jenis)->toBe(BansosJenis::Pkh)
        ->and($fresh->sumber_dana)->toBe(SumberDana::Apbn)
        ->and($fresh->aktif)->toBeTrue();
});

it('has many disbursements', function () {
    $program = BansosProgram::factory()->create();
    BansosDisbursement::factory()->count(3)->create([
        'program_id' => $program->id,
    ]);

    expect($program->disbursements)->toHaveCount(3);
});

it('stores and retrieves nominal as integer', function () {
    $disbursement = BansosDisbursement::factory()->create([
        'nominal' => 750000,
    ]);

    $fresh = $disbursement->fresh();

    expect($fresh->nominal)->toBe(750000)
        ->and($fresh->nominal)->toBeInt();
});

it('casts disbursement status to enum', function () {
    $disbursement = BansosDisbursement::factory()->create([
        'status' => DisbursementStatus::Disalurkan,
    ]);

    expect($disbursement->fresh()->status)->toBe(DisbursementStatus::Disalurkan);
});

it('links a disbursement to its program', function () {
    $program = BansosProgram::factory()->create();
    $disbursement = BansosDisbursement::factory()->create([
        'program_id' => $program->id,
    ]);

    expect($disbursement->program)->toBeInstanceOf(BansosProgram::class)
        ->and($disbursement->program->id)->toBe($program->id);
});
