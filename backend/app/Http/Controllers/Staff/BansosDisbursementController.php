<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StoreBansosDisbursementRequest;
use App\Http\Requests\Staff\UpdateBansosDisbursementRequest;
use App\Http\Resources\Staff\StaffDisbursementResource;
use App\Models\BansosDisbursement;
use App\Services\PublicPortal\PublicAggregateCache;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BansosDisbursementController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = BansosDisbursement::query()->with('program');
        $this->applyFilters($query, $request);

        $perPage = max(1, min((int) $request->input('per_page', 25), 100));

        return StaffDisbursementResource::collection($query->orderByDesc('id')->paginate($perPage));
    }

    public function show(BansosDisbursement $disbursement): StaffDisbursementResource
    {
        $disbursement->loadMissing('program');

        return new StaffDisbursementResource($disbursement);
    }

    public function store(StoreBansosDisbursementRequest $request): JsonResponse
    {
        $disbursement = BansosDisbursement::create($request->validated());
        $disbursement->loadMissing('program');

        AuditLogger::record(
            'disbursement.create',
            'BansosDisbursement',
            $disbursement->id,
            [],
            $this->snapshot($disbursement),
        );
        app(PublicAggregateCache::class)->forgetAll();

        return (new StaffDisbursementResource($disbursement))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateBansosDisbursementRequest $request, BansosDisbursement $disbursement): StaffDisbursementResource
    {
        $disbursement->loadMissing('program');

        $before = $this->snapshot($disbursement);

        $disbursement->update($request->validated());
        $disbursement->refresh();

        AuditLogger::record(
            'disbursement.update',
            'BansosDisbursement',
            $disbursement->id,
            $before,
            $this->snapshot($disbursement),
        );
        app(PublicAggregateCache::class)->forgetAll();

        return new StaffDisbursementResource($disbursement);
    }

    public function destroy(BansosDisbursement $disbursement): JsonResponse
    {
        $id = $disbursement->id;

        $before = $this->snapshot($disbursement);

        $disbursement->delete();

        AuditLogger::record(
            'disbursement.delete',
            'BansosDisbursement',
            $id,
            $before,
            [],
        );
        app(PublicAggregateCache::class)->forgetAll();

        return response()->json(['message' => 'Data penyaluran berhasil dihapus.']);
    }

    private function applyFilters($query, Request $request): void
    {
        foreach (['program_id', 'status', 'periode', 'individual_id'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->input($field));
            }
        }
    }

    private function snapshot(BansosDisbursement $disbursement): array
    {
        return [
            'id' => $disbursement->id,
            'program_id' => $disbursement->program_id,
            'individual_id' => $disbursement->individual_id,
            'household_id' => $disbursement->household_id,
            'periode' => $disbursement->periode,
            'nominal' => $disbursement->nominal,
            'status' => $disbursement->status->value,
            'tanggal_salur' => $disbursement->tanggal_salur?->toDateString(),
            'metode' => $disbursement->metode,
        ];
    }
}
