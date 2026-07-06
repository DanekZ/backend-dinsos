<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StoreHouseholdRequest;
use App\Http\Requests\Staff\UpdateHouseholdRequest;
use App\Http\Resources\Staff\StaffHouseholdResource;
use App\Models\Household;
use App\Services\PublicPortal\PublicAggregateCache;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class HouseholdController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Household::query()->with('kelurahan');

        if ($request->filled('kelurahan_id')) {
            $query->where('kelurahan_id', (int) $request->query('kelurahan_id'));
        }

        if ($request->filled('desil')) {
            $query->where('desil', (int) $request->query('desil'));
        }

        $perPage = min(max((int) $request->integer('per_page', 15), 1), 100);

        $households = $query->orderByDesc('id')->paginate(perPage: $perPage);

        return StaffHouseholdResource::collection($households);
    }

    public function show(Household $household): StaffHouseholdResource
    {
        $household->load('kelurahan');

        return new StaffHouseholdResource($household);
    }

    public function store(StoreHouseholdRequest $request): JsonResponse
    {
        $household = new Household;
        $this->fillHousehold($household, $request->validated());
        $household->save();
        AuditLogger::record(
            'household.create',
            'households',
            $household->id,
            [],
            $this->auditSnapshot($household),
        );

        $household->load('kelurahan');
        app(PublicAggregateCache::class)->forgetAll();
        return (new StaffHouseholdResource($household))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateHouseholdRequest $request, Household $household): StaffHouseholdResource
    {
        $before = $this->auditSnapshot($household);

        $this->fillHousehold($household, $request->validated());
        $household->save();

        AuditLogger::record(
            'household.update',
            'households',
            $household->id,
            $before,
            $this->auditSnapshot($household),
        );

        $household->load('kelurahan');
        app(PublicAggregateCache::class)->forgetAll();

        return new StaffHouseholdResource($household);
    }

    public function destroy(Household $household): JsonResponse
    {
        $before = $this->auditSnapshot($household);
        $id = $household->id;
        $household->delete();

        AuditLogger::record(
            'household.delete',
            'households',
            $id,
            $before,
            [],
        );
        app(PublicAggregateCache::class)->forgetAll();

        return response()->json(null, 204);
    }

    private function fillHousehold(Household $household, array $data): void
    {
        $household->no_kk = $data['no_kk'];
        $household->alamat = $data['alamat'];
        $household->kelurahan_id = $data['kelurahan_id'];
        $household->desil = $data['desil'];
    }

    /**
     * Build an audit snapshot from NON-PII fields only.
     * Plaintext no_kk and alamat are intentionally omitted (UU PDP / PII).
     */
    private function auditSnapshot(Household $h): array
    {
        return [
            'id' => $h->id,
            'no_kk_hash' => $h->no_kk_hash,   // non-reversible identifier
            'kelurahan_id' => $h->kelurahan_id,
            'desil' => $h->desil,
            'source_import_id' => $h->source_import_id,
        ];
    }
}
