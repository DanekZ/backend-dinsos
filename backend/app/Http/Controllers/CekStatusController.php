<?php

namespace App\Http\Controllers;

use App\Models\BansosDisbursement;
use App\Models\Individual;
use App\Models\RecipientLink;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CekStatusController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        /** @var RecipientLink|null $link */
        $link = RecipientLink::query()
            ->where('user_id', $user->id)
            ->whereNotNull('verified_at')
            ->first();

        if ($link === null && $user->sso_sub !== null) {
            $link = RecipientLink::query()
                ->where('sso_sub', $user->sso_sub)
                ->whereNotNull('verified_at')
                ->first();
        }

        if ($link === null) {
            return response()->json([
                'message' => 'Akun belum tertaut ke data penerima.',
            ], 409);
        }

        $individual = Individual::query()
            ->where('nik_hash', $link->nik_hash)
            ->first();

        if ($individual === null) {
            return response()->json([
                'message' => 'Akun belum tertaut ke data penerima.',
            ], 409);
        }

        $disbursements = BansosDisbursement::query()
            ->where('individual_id', $individual->id)
            ->orderByDesc('tanggal_salur')
            ->get()
            ->map(fn (BansosDisbursement $d) => [
                'id'           => $d->id,
                'program_id'   => $d->program_id,
                'periode'      => $d->periode,
                'nominal'      => $d->nominal,
                'status'       => $d->status instanceof \BackedEnum ? $d->status->value : $d->status,
                'tanggal_salur' => optional($d->tanggal_salur)->toDateString(),
            ])
            ->all();

        AuditLogger::record(
            action: 'penerima.cek_status',
            entity: 'individual',
            entityId: $individual->id,
            before: [],
            after: [],
        );

        $desil = $individual->household?->desil;

        return response()->json([
            'data' => [
                'profil' => [
                    'nama' => $individual->nama,
                    'nik'  => $individual->nik,
                ],
                'desil'         => $desil,
                'difabel'       => (bool) $individual->is_difabel,
                'disbursements' => $disbursements,
            ],
        ]);
    }
}
