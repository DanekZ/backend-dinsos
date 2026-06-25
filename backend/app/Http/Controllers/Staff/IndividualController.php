<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StoreIndividualRequest;
use App\Http\Requests\Staff\UpdateIndividualRequest;
use App\Http\Resources\Staff\StaffIndividualResource;
use App\Models\Individual;
use App\Support\Audit\AuditLogger;
use App\Support\Pii\NikHasher;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IndividualController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Individual::query()->with(['household.kelurahan', 'disabilities']);

        if ($request->filled('household_id')) {
            $query->where('household_id', $request->integer('household_id'));
        }

        if ($request->has('is_difabel') && $request->query('is_difabel') !== null && $request->query('is_difabel') !== '') {
            $query->where('is_difabel', filter_var($request->query('is_difabel'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('kelurahan')) {
            $kelurahanId = $request->integer('kelurahan');
            $query->whereHas('household', function ($q) use ($kelurahanId) {
                $q->where('kelurahan_id', $kelurahanId);
            });
        }

        $perPage = min(max((int) $request->integer('per_page', 15), 1), 100);

        $individuals = $query->orderByDesc('id')->paginate(perPage: $perPage);

        return StaffIndividualResource::collection($individuals);
    }

    public function show(Individual $individual): StaffIndividualResource
    {
        $individual->load(['household.kelurahan', 'disabilities']);

        return new StaffIndividualResource($individual);
    }

    public function store(StoreIndividualRequest $request): JsonResponse
    {
        $data = $request->validated();

        $this->assertNikUnique($data['nik']);

        try {
            $individual = DB::transaction(function () use ($data) {
                $individual = Individual::create([
                    'nik'               => $data['nik'],
                    'nama'              => $data['nama'],
                    'tgl_lahir'         => $data['tgl_lahir'],
                    'jenis_kelamin'     => $data['jenis_kelamin'],
                    'household_id'      => $data['household_id'],
                    'hubungan_keluarga' => $data['hubungan_keluarga'] ?? null,
                    'is_difabel'        => $data['is_difabel'] ?? false,
                ]);

                $this->syncDisabilities($individual, $data['disabilities'] ?? []);

                return $individual;
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23505' || str_contains((string) $e->getMessage(), 'individuals_nik_hash_unique')) {
                throw ValidationException::withMessages([
                    'nik' => ['NIK sudah terdaftar.'],
                ]);
            }
            throw $e;
        }

        $individual->load(['household.kelurahan', 'disabilities']);

        AuditLogger::record('individual.create', 'Individual', $individual->id, [], $this->auditSnapshot($individual));

        return (new StaffIndividualResource($individual))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateIndividualRequest $request, Individual $individual): StaffIndividualResource
    {
        $data = $request->validated();

        $this->assertNikUnique($data['nik'], $individual->id);

        $before = $this->auditSnapshot($individual);

        try {
            DB::transaction(function () use ($individual, $data) {
                $individual->update([
                    'nik'               => $data['nik'],
                    'nama'              => $data['nama'],
                    'tgl_lahir'         => $data['tgl_lahir'],
                    'jenis_kelamin'     => $data['jenis_kelamin'],
                    'household_id'      => $data['household_id'],
                    'hubungan_keluarga' => $data['hubungan_keluarga'] ?? null,
                    'is_difabel'        => $data['is_difabel'] ?? false,
                ]);

                if (array_key_exists('disabilities', $data)) {
                    $individual->disabilities()->delete();
                    $this->syncDisabilities($individual, $data['disabilities']);
                }
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23505' || str_contains((string) $e->getMessage(), 'individuals_nik_hash_unique')) {
                throw ValidationException::withMessages([
                    'nik' => ['NIK sudah terdaftar.'],
                ]);
            }
            throw $e;
        }

        $individual->refresh()->load(['household.kelurahan', 'disabilities']);

        AuditLogger::record('individual.update', 'Individual', $individual->id, $before, $this->auditSnapshot($individual));

        return new StaffIndividualResource($individual);
    }

    public function destroy(Individual $individual): JsonResponse
    {
        $before = $this->auditSnapshot($individual);
        $id = $individual->id;

        DB::transaction(function () use ($individual) {
            $individual->disabilities()->delete();
            $individual->delete();
        });

        AuditLogger::record('individual.delete', 'Individual', $id, $before, []);

        return response()->json(['message' => 'Data individu berhasil dihapus.']);
    }

    /**
     * Build a NON-PII audit snapshot (no plaintext nik).
     *
     * @return array<string, mixed>
     */
    private function auditSnapshot(Individual $individual): array
    {
        return [
            'id'                => $individual->id,
            'nik_hash'          => $individual->nik_hash,
            'household_id'      => $individual->household_id,
            'jenis_kelamin'     => $individual->jenis_kelamin,
            'is_difabel'        => $individual->is_difabel,
            'hubungan_keluarga' => $individual->hubungan_keluarga,
            'source_import_id'  => $individual->source_import_id,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $disabilities
     */
    private function syncDisabilities(Individual $individual, array $disabilities): void
    {
        foreach ($disabilities as $disability) {
            $individual->disabilities()->create([
                'jenis'      => $disability['jenis'],
                'tingkat'    => $disability['tingkat'],
                'keterangan' => $disability['keterangan'] ?? null,
            ]);
        }
    }

    /**
     * Reject a duplicate NIK with a clean 422 (never a 500 unique-violation).
     */
    private function assertNikUnique(string $nik, ?int $ignoreId = null): void
    {
        $hash = NikHasher::hash($nik);

        $query = Individual::query()->where('nik_hash', $hash);
        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'nik' => ['NIK sudah terdaftar.'],
            ]);
        }
    }
}
