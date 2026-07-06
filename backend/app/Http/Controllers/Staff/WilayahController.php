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
            ->map(fn (Kecamatan $k) => $this->kecamatanItem($k));

        return response()->json(['data' => $kecamatan]);
    }

    public function kelurahan(Request $request): JsonResponse
    {
        $validated = $this->validatedKelurahan($request);

        $kelurahan = Kelurahan::query()
            ->when(isset($validated['kecamatan_id']), fn ($q) => $q->where('kecamatan_id', $validated['kecamatan_id']))
            ->orderBy('nama')
            ->get()
            ->map(fn (Kelurahan $kel) => $this->kelurahanItem($kel));

        return response()->json(['data' => $kelurahan]);
    }

    private function validatedKelurahan(Request $request): array
    {
        return $request->validate([
            'kecamatan_id' => ['nullable', 'integer', 'exists:kecamatan,id'],
        ], [
            'kecamatan_id.integer' => 'Kecamatan tidak valid.',
            'kecamatan_id.exists' => 'Kecamatan tidak ditemukan.',
        ]);
    }

    private function kecamatanItem(Kecamatan $kecamatan): array
    {
        return [
            'id' => $kecamatan->id,
            'nama' => $kecamatan->nama,
            'kelurahans' => $kecamatan->kelurahans->map(fn (Kelurahan $kel) => $this->kelurahanItem($kel))->values(),
        ];
    }

    private function kelurahanItem(Kelurahan $kelurahan): array
    {
        return [
            'id' => $kelurahan->id,
            'nama' => $kelurahan->nama,
            'kecamatan_id' => $kelurahan->kecamatan_id,
        ];
    }
}
