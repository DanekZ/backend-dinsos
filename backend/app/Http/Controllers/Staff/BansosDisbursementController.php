<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StoreBansosDisbursementRequest;
use App\Http\Requests\Staff\UpdateBansosDisbursementRequest;
use App\Http\Resources\Staff\StaffDisbursementResource;
use App\Models\BansosDisbursement;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BansosDisbursementController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = BansosDisbursement::query()->with('program');

        if ($request->filled('program_id')) {
            $query->where('program_id', $request->integer('program_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('periode')) {
            $query->where('periode', $request->string('periode'));
        }

        if ($request->filled('individual_id')) {
            $query->where('individual_id', $request->integer('individual_id'));
        }

        $perPage = max(1, min((int) $request->input('per_page', 25), 100));
        $disbursements = $query->orderByDesc('id')->paginate($perPage);

        return StaffDisbursementResource::collection($disbursements);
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
            [
                'id' => $disbursement->id,
                'program_id' => $disbursement->program_id,
                'individual_id' => $disbursement->individual_id,
                'household_id' => $disbursement->household_id,
                'periode' => $disbursement->periode,
                'nominal' => $disbursement->nominal,
                'status' => $disbursement->status->value,
                'tanggal_salur' => $disbursement->tanggal_salur?->toDateString(),
                'metode' => $disbursement->metode,
            ],
        );

        return (new StaffDisbursementResource($disbursement))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateBansosDisbursementRequest $request, BansosDisbursement $disbursement): StaffDisbursementResource
    {
        $disbursement->loadMissing('program');

        $before = [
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

        $disbursement->update($request->validated());
        $disbursement->refresh();

        AuditLogger::record(
            'disbursement.update',
            'BansosDisbursement',
            $disbursement->id,
            $before,
            [
                'id' => $disbursement->id,
                'program_id' => $disbursement->program_id,
                'individual_id' => $disbursement->individual_id,
                'household_id' => $disbursement->household_id,
                'periode' => $disbursement->periode,
                'nominal' => $disbursement->nominal,
                'status' => $disbursement->status->value,
                'tanggal_salur' => $disbursement->tanggal_salur?->toDateString(),
                'metode' => $disbursement->metode,
            ],
        );

        return new StaffDisbursementResource($disbursement);
    }

    public function destroy(BansosDisbursement $disbursement): JsonResponse
    {
        $id = $disbursement->id;

        $before = [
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

        $disbursement->delete();

        AuditLogger::record(
            'disbursement.delete',
            'BansosDisbursement',
            $id,
            $before,
            [],
        );

        return response()->json(['message' => 'Data penyaluran berhasil dihapus.']);
    }
}
