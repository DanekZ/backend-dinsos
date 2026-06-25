<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Kecamatan;
use App\Models\Kelurahan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WilayahController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $kecamatan = Kecamatan::query()
            ->with(['kelurahans' => fn ($q) => $q->orderBy('nama')])
            ->orderBy('nama')
            ->get()
            ->map(fn (Kecamatan $k) => [
                'id' => $k->id,
                'nama' => $k->nama,
                'kelurahans' => $k->kelurahans->map(fn (Kelurahan $kel) => [
                    'id' => $kel->id,
                    'nama' => $kel->nama,
                    'kecamatan_id' => $kel->kecamatan_id,
                ])->values(),
            ]);

        return response()->json(['data' => $kecamatan]);
    }

    public function kelurahan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'kecamatan_id' => ['nullable', 'integer', 'exists:kecamatan,id'],
        ], [
            'kecamatan_id.integer' => 'Kecamatan tidak valid.',
            'kecamatan_id.exists' => 'Kecamatan tidak ditemukan.',
        ]);

        $kelurahan = Kelurahan::query()
            ->when(
                isset($validated['kecamatan_id']),
                fn ($q) => $q->where('kecamatan_id', $validated['kecamatan_id'])
            )
            ->orderBy('nama')
            ->get()
            ->map(fn (Kelurahan $kel) => [
                'id' => $kel->id,
                'nama' => $kel->nama,
                'kecamatan_id' => $kel->kecamatan_id,
            ]);

        return response()->json(['data' => $kelurahan]);
    }
}
