<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StoreHouseholdRequest;
use App\Http\Requests\Staff\UpdateHouseholdRequest;
use App\Http\Resources\Staff\StaffHouseholdResource;
use App\Models\Household;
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

        $households = $query->orderByDesc('id')->paginate(
            perPage: (int) $request->integer('per_page', 15)
        );

        return StaffHouseholdResource::collection($households);
    }

    public function show(Household $household): StaffHouseholdResource
    {
        $household->load('kelurahan');

        return new StaffHouseholdResource($household);
    }

    public function store(StoreHouseholdRequest $request): JsonResponse
    {
        $household = new Household();
        $household->no_kk = $request->validated('no_kk');
        $household->alamat = $request->validated('alamat');
        $household->kelurahan_id = $request->validated('kelurahan_id');
        $household->desil = $request->validated('desil');
        $household->save();

        AuditLogger::record(
            'household.create',
            'households',
            $household->id,
            [],
            [
                'no_kk' => $household->no_kk,
                'alamat' => $household->alamat,
                'kelurahan_id' => $household->kelurahan_id,
                'desil' => $household->desil,
            ],
        );

        $household->load('kelurahan');

        return (new StaffHouseholdResource($household))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateHouseholdRequest $request, Household $household): StaffHouseholdResource
    {
        $before = [
            'no_kk' => $household->no_kk,
            'alamat' => $household->alamat,
            'kelurahan_id' => $household->kelurahan_id,
            'desil' => $household->desil,
        ];

        $household->no_kk = $request->validated('no_kk');
        $household->alamat = $request->validated('alamat');
        $household->kelurahan_id = $request->validated('kelurahan_id');
        $household->desil = $request->validated('desil');
        $household->save();

        AuditLogger::record(
            'household.update',
            'households',
            $household->id,
            $before,
            [
                'no_kk' => $household->no_kk,
                'alamat' => $household->alamat,
                'kelurahan_id' => $household->kelurahan_id,
                'desil' => $household->desil,
            ],
        );

        $household->load('kelurahan');

        return new StaffHouseholdResource($household);
    }

    public function destroy(Household $household): JsonResponse
    {
        $before = [
            'no_kk' => $household->no_kk,
            'alamat' => $household->alamat,
            'kelurahan_id' => $household->kelurahan_id,
            'desil' => $household->desil,
        ];

        $id = $household->id;
        $household->delete();

        AuditLogger::record(
            'household.delete',
            'households',
            $id,
            $before,
            [],
        );

        return response()->json(null, 204);
    }
}
