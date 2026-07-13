<?php

use App\Enums\BansosJenis;
use App\Enums\DisabilityLevel;
use App\Enums\DisabilityType;
use App\Enums\DisbursementStatus;
use App\Enums\SumberDana;
use App\Enums\UserRole;
use App\Http\Resources\Staff\StaffDisbursementResource;
use App\Http\Resources\Staff\StaffHouseholdResource;
use App\Http\Resources\Staff\StaffIndividualResource;
use App\Http\Resources\Staff\StaffProgramResource;
use App\Http\Resources\Staff\StaffUserResource;
use App\Models\BansosDisbursement;
use App\Models\BansosProgram;
use App\Models\Disability;
use App\Models\Household;
use App\Models\Individual;
use App\Models\Kecamatan;
use App\Models\Kelurahan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function staffTestMakeKelurahan(): Kelurahan
{
    $kec = Kecamatan::create(['nama' => 'Bontang Utara']);

    return Kelurahan::create(['kecamatan_id' => $kec->id, 'nama' => 'Guntung']);
}

function staffTestMakeIndividualWithDisability(): Individual
{
    $kel = staffTestMakeKelurahan();

    $household = Household::create([
        'no_kk' => '6474010101010001',
        'alamat' => 'Jl. Mawar No. 1',
        'kelurahan_id' => $kel->id,
        'desil' => 1,
        'source_import_id' => null,
    ]);

    $individual = Individual::create([
        'nik' => '6474010101010001',
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-01-01',
        'jenis_kelamin' => 'L',
        'household_id' => $household->id,
        'hubungan_keluarga' => 'Kepala Keluarga',
        'is_difabel' => true,
        'source_import_id' => null,
    ]);

    Disability::create([
        'individual_id' => $individual->id,
        'jenis' => DisabilityType::Netra,
        'tingkat' => DisabilityLevel::Berat,
        'keterangan' => 'Tunanetra total',
    ]);

    return $individual->fresh(['household.kelurahan', 'disabilities']);
}

function editorRequest(): Request
{
    $request = Request::create('/');
    $request->setUserResolver(fn () => \App\Models\User::factory()->create(['role' => UserRole::operator]));

    return $request;
}

function viewerRequest(): Request
{
    $request = Request::create('/');
    $request->setUserResolver(fn () => \App\Models\User::factory()->create(['role' => UserRole::viewer]));

    return $request;
}

it('StaffIndividualResource masks nik and nested no_kk for a viewer', function () {
    $individual = staffTestMakeIndividualWithDisability();

    $data = (new StaffIndividualResource($individual))->toArray(viewerRequest());

    expect($data['nik'])->toBe('647401******0001')
        ->and($data['household']['no_kk'])->toBe('647401******0001');
});

it('StaffHouseholdResource exposes decrypted no_kk, alamat and nested kelurahan', function () {
    $individual = staffTestMakeIndividualWithDisability();
    $household = $individual->household;

    $data = (new StaffHouseholdResource($household))->toArray(editorRequest());

    expect($data['id'])->toBe($household->id)
        ->and($data['no_kk'])->toBe('6474010101010001')
        ->and($data['alamat'])->toBe('Jl. Mawar No. 1')
        ->and($data['desil'])->toBe(1)
        ->and($data['source_import_id'])->toBeNull()
        ->and($data['kelurahan'])->toMatchArray(['nama' => 'Guntung'])
        ->and($data['kelurahan']['id'])->toBe($household->kelurahan_id)
        ->and($data)->toHaveKeys(['created_at', 'updated_at']);
});

it('StaffIndividualResource exposes decrypted nik plus nested household and disabilities', function () {
    $individual = staffTestMakeIndividualWithDisability();

    $data = (new StaffIndividualResource($individual))->toArray(editorRequest());

    expect($data['id'])->toBe($individual->id)
        ->and($data['nik'])->toBe('6474010101010001')
        ->and($data['nama'])->toBe('Budi Santoso')
        ->and($data['jenis_kelamin'])->toBe('L')
        ->and($data['hubungan_keluarga'])->toBe('Kepala Keluarga')
        ->and($data['is_difabel'])->toBeTrue()
        ->and($data['source_import_id'])->toBeNull()
        ->and($data['household'])->toMatchArray([
            'id' => $individual->household_id,
            'no_kk' => '6474010101010001',
        ])
        ->and($data['household']['kelurahan'])->toMatchArray(['nama' => 'Guntung'])
        ->and($data['disabilities'])->toHaveCount(1)
        ->and($data['disabilities'][0]->toArray(Request::create('/')))->toMatchArray([
            'jenis' => 'netra',
            'tingkat' => 'berat',
            'keterangan' => 'Tunanetra total',
        ])
        ->and($data)->toHaveKeys(['created_at', 'updated_at']);
});

it('StaffProgramResource emits enum values', function () {
    $program = BansosProgram::create([
        'nama' => 'PKH 2026',
        'jenis' => BansosJenis::Pkh,
        'sumber_dana' => SumberDana::Apbn,
        'periode_mulai' => '2026-01-01',
        'aktif' => true,
    ]);

    $data = (new StaffProgramResource($program))->toArray(Request::create('/'));

    expect($data)->toMatchArray([
        'id' => $program->id,
        'nama' => 'PKH 2026',
        'jenis' => 'pkh',
        'sumber_dana' => 'apbn',
        'aktif' => true,
    ])->and($data)->toHaveKeys(['periode_mulai', 'created_at', 'updated_at']);
});

it('StaffDisbursementResource emits nested program and status value', function () {
    $individual = staffTestMakeIndividualWithDisability();

    $program = BansosProgram::create([
        'nama' => 'PKH 2026',
        'jenis' => BansosJenis::Pkh,
        'sumber_dana' => SumberDana::Apbn,
        'periode_mulai' => '2026-01-01',
        'aktif' => true,
    ]);

    $disbursement = BansosDisbursement::create([
        'program_id' => $program->id,
        'individual_id' => $individual->id,
        'household_id' => null,
        'periode' => '2026-01',
        'nominal' => 750000,
        'status' => DisbursementStatus::Disalurkan,
        'tanggal_salur' => '2026-01-15',
        'metode' => 'transfer',
        'source_import_id' => null,
    ])->fresh('program');

    $data = (new StaffDisbursementResource($disbursement))->toArray(Request::create('/'));

    expect($data)->toMatchArray([
        'id' => $disbursement->id,
        'individual_id' => $individual->id,
        'household_id' => null,
        'periode' => '2026-01',
        'nominal' => 750000,
        'status' => 'disalurkan',
        'metode' => 'transfer',
    ])
        ->and($data['program'])->toMatchArray(['id' => $program->id, 'nama' => 'PKH 2026'])
        ->and($data)->toHaveKey('tanggal_salur');
});

it('StaffUserResource exposes role value but NEVER password', function () {
    $user = User::factory()->create([
        'nama' => 'Admin Satu',
        'email' => 'admin.satu@dinsos.test',
        'role' => UserRole::admin,
        'kelurahan_scope_id' => null,
        'is_break_glass' => false,
        'aktif' => true,
    ]);

    $data = (new StaffUserResource($user))->toArray(Request::create('/'));

    expect($data)->toMatchArray([
        'id' => $user->id,
        'nama' => 'Admin Satu',
        'email' => 'admin.satu@dinsos.test',
        'role' => 'admin',
        'kelurahan_scope_id' => null,
        'is_break_glass' => false,
        'aktif' => true,
    ])
        ->and($data)->not->toHaveKey('password')
        ->and($data)->not->toHaveKey('remember_token')
        ->and(json_encode($data))->not->toContain('password');
});

it('StaffHouseholdResource emits no kelurahan queries when relation is not eager-loaded', function () {
    $individual = staffTestMakeIndividualWithDisability();
    // Reload household WITHOUT eager-loading kelurahan
    $household = Household::find($individual->household_id);

    $kelurahanQueryCount = 0;
    DB::listen(function ($query) use (&$kelurahanQueryCount) {
        if (str_contains(strtolower($query->sql), 'kelurahan')) {
            $kelurahanQueryCount++;
        }
    });

    // Use resolve() so MissingValue keys are filtered out of the final array
    $data = (new StaffHouseholdResource($household))->resolve(Request::create('/'));

    // kelurahan key must be absent (omitted by whenLoaded) — no lazy queries fired
    expect($kelurahanQueryCount)->toBe(0)
        ->and(array_key_exists('kelurahan', $data))->toBeFalse();
});
