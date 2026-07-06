<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StoreIndividualRequest;
use App\Http\Requests\Staff\UpdateIndividualRequest;
use App\Http\Resources\Staff\StaffIndividualResource;
use App\Models\Individual;
use App\Services\PublicPortal\PublicAggregateCache;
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
        $this->applyFilters($query, $request);

        $perPage = min(max((int) $request->integer('per_page', 15), 1), 100);

        return StaffIndividualResource::collection(
            $query->orderByDesc('id')->paginate(perPage: $perPage)
        );
    }

    public function show(Individual $individual): StaffIndividualResource
    {
        $individual->load(['household.kelurahan', 'disabilities']);
        AuditLogger::record('individual.view_detail', 'Individual', $individual->id, [], $this->auditSnapshot($individual));

        return new StaffIndividualResource($individual);
    }

    public function store(StoreIndividualRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->assertNikUnique($data['nik']);

        try {
            $individual = $this->createIndividual($data);
        } catch (QueryException $e) {
            $this->handleDuplicateNik($e);
        }

        $individual->load(['household.kelurahan', 'disabilities']);

        AuditLogger::record('individual.create', 'Individual', $individual->id, [], $this->auditSnapshot($individual));
        app(PublicAggregateCache::class)->forgetAll();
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
            $this->updateIndividual($individual, $data);
        } catch (QueryException $e) {
            $this->handleDuplicateNik($e);
        }

        $individual->refresh()->load(['household.kelurahan', 'disabilities']);

        AuditLogger::record('individual.update', 'Individual', $individual->id, $before, $this->auditSnapshot($individual));
        app(PublicAggregateCache::class)->forgetAll();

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
        app(PublicAggregateCache::class)->forgetAll();

        return response()->json(['message' => 'Data individu berhasil dihapus.']);
    }

    private function applyFilters($query, Request $request): void
    {
        if ($request->filled('household_id')) {
            $query->where('household_id', $request->integer('household_id'));
        }

        $this->applyDifabelFilter($query, $request);
        $this->applyKelurahanFilter($query, $request);
    }

    private function applyDifabelFilter($query, Request $request): void
    {
        if (! $request->has('is_difabel') || $request->query('is_difabel') === '') {
            return;
        }

        $query->where('is_difabel', filter_var($request->query('is_difabel'), FILTER_VALIDATE_BOOLEAN));
    }

    private function applyKelurahanFilter($query, Request $request): void
    {
        if (! $request->filled('kelurahan')) {
            return;
        }

        $query->whereHas('household', fn ($q) => $q->where('kelurahan_id', $request->integer('kelurahan')));
    }

    private function createIndividual(array $data): Individual
    {
        return DB::transaction(function () use ($data) {
            $individual = Individual::create($this->individualPayload($data));
            $this->syncDisabilities($individual, $data['disabilities'] ?? []);

            return $individual;
        });
    }

    private function updateIndividual(Individual $individual, array $data): void
    {
        DB::transaction(function () use ($individual, $data) {
            $individual->update($this->individualPayload($data));
            $this->replaceDisabilities($individual, $data);
        });
    }

    private function individualPayload(array $data): array
    {
        return [
            'nik' => $data['nik'],
            'nama' => $data['nama'],
            'tgl_lahir' => $data['tgl_lahir'],
            'jenis_kelamin' => $data['jenis_kelamin'],
            'household_id' => $data['household_id'],
            'hubungan_keluarga' => $data['hubungan_keluarga'] ?? null,
            'is_difabel' => $data['is_difabel'] ?? false,
        ];
    }

    private function replaceDisabilities(Individual $individual, array $data): void
    {
        if (! array_key_exists('disabilities', $data)) {
            return;
        }

        $individual->disabilities()->delete();
        $this->syncDisabilities($individual, $data['disabilities']);
    }

    /**
     * Build a NON-PII audit snapshot (no plaintext nik).
     *
     * @return array<string, mixed>
     */
    private function auditSnapshot(Individual $individual): array
    {
        return [
            'id' => $individual->id,
            'nik_hash' => $individual->nik_hash,
            'household_id' => $individual->household_id,
            'jenis_kelamin' => $individual->jenis_kelamin,
            'is_difabel' => $individual->is_difabel,
            'hubungan_keluarga' => $individual->hubungan_keluarga,
            'source_import_id' => $individual->source_import_id,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $disabilities
     */
    private function syncDisabilities(Individual $individual, array $disabilities): void
    {
        foreach ($disabilities as $disability) {
            $individual->disabilities()->create([
                'jenis' => $disability['jenis'],
                'tingkat' => $disability['tingkat'],
                'keterangan' => $disability['keterangan'] ?? null,
            ]);
        }
    }

    private function handleDuplicateNik(QueryException $e): never
    {
        if ($e->getCode() !== '23505' && ! str_contains((string) $e->getMessage(), 'individuals_nik_hash_unique')) {
            throw $e;
        }

        throw ValidationException::withMessages(['nik' => ['NIK sudah terdaftar.']]);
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
