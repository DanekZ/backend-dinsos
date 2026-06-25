<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StoreBansosProgramRequest;
use App\Http\Requests\Staff\UpdateBansosProgramRequest;
use App\Http\Resources\Staff\StaffProgramResource;
use App\Models\BansosProgram;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BansosProgramController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = min(max((int) $request->integer('per_page', 25), 1), 100);

        $programs = BansosProgram::query()
            ->orderByDesc('id')
            ->paginate($perPage);

        return StaffProgramResource::collection($programs);
    }

    public function show(BansosProgram $bansosProgram): StaffProgramResource
    {
        return new StaffProgramResource($bansosProgram);
    }

    public function store(StoreBansosProgramRequest $request): JsonResponse
    {
        $program = BansosProgram::create($request->validated());

        AuditLogger::record(
            'program.create',
            'BansosProgram',
            $program->id,
            [],
            [
                'id'           => $program->id,
                'nama'         => $program->nama,
                'jenis'        => $program->jenis->value,
                'sumber_dana'  => $program->sumber_dana->value,
                'periode_mulai' => $program->periode_mulai?->format('Y-m-d'),
                'aktif'        => $program->aktif,
            ],
        );

        return (new StaffProgramResource($program))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateBansosProgramRequest $request, BansosProgram $bansosProgram): StaffProgramResource
    {
        $before = [
            'id'           => $bansosProgram->id,
            'nama'         => $bansosProgram->nama,
            'jenis'        => $bansosProgram->jenis->value,
            'sumber_dana'  => $bansosProgram->sumber_dana->value,
            'periode_mulai' => $bansosProgram->periode_mulai?->format('Y-m-d'),
            'aktif'        => $bansosProgram->aktif,
        ];

        $bansosProgram->update($request->validated());
        $bansosProgram->refresh();

        AuditLogger::record(
            'program.update',
            'BansosProgram',
            $bansosProgram->id,
            $before,
            [
                'id'           => $bansosProgram->id,
                'nama'         => $bansosProgram->nama,
                'jenis'        => $bansosProgram->jenis->value,
                'sumber_dana'  => $bansosProgram->sumber_dana->value,
                'periode_mulai' => $bansosProgram->periode_mulai?->format('Y-m-d'),
                'aktif'        => $bansosProgram->aktif,
            ],
        );

        return new StaffProgramResource($bansosProgram);
    }

    public function destroy(BansosProgram $bansosProgram): JsonResponse
    {
        $before = [
            'id'           => $bansosProgram->id,
            'nama'         => $bansosProgram->nama,
            'jenis'        => $bansosProgram->jenis->value,
            'sumber_dana'  => $bansosProgram->sumber_dana->value,
            'periode_mulai' => $bansosProgram->periode_mulai?->format('Y-m-d'),
            'aktif'        => $bansosProgram->aktif,
        ];
        $id = $bansosProgram->id;

        $bansosProgram->delete();

        AuditLogger::record(
            'program.delete',
            'BansosProgram',
            $id,
            $before,
            [],
        );

        return response()->json(['message' => 'Program bansos berhasil dihapus.']);
    }
}
