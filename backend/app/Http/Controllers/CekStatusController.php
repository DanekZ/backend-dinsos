<?php

namespace App\Http\Controllers;

use App\Models\BansosDisbursement;
use App\Models\Individual;
use App\Models\RecipientLink;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CekStatusController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $link = $this->verifiedLink($request->user());
        $individual = $link ? $this->linkedIndividual($link) : null;

        if ($individual === null) {
            return $this->unlinkedResponse();
        }

        $this->auditCheck($individual);

        return response()->json(['data' => $this->payload($individual)]);
    }

    private function verifiedLink(User $user): ?RecipientLink
    {
        return $this->linkByUser($user) ?? $this->linkBySsoSub($user);
    }

    private function linkByUser(User $user): ?RecipientLink
    {
        return RecipientLink::query()
            ->where('user_id', $user->id)
            ->whereNotNull('verified_at')
            ->first();
    }

    private function linkBySsoSub(User $user): ?RecipientLink
    {
        if ($user->sso_sub === null) {
            return null;
        }

        return RecipientLink::query()
            ->where('sso_sub', $user->sso_sub)
            ->whereNotNull('verified_at')
            ->first();
    }

    private function linkedIndividual(RecipientLink $link): ?Individual
    {
        return Individual::query()
            ->where('nik_hash', $link->nik_hash)
            ->first();
    }

    private function unlinkedResponse(): JsonResponse
    {
        return response()->json([
            'message' => 'Akun belum tertaut ke data penerima.',
        ], 409);
    }

    private function auditCheck(Individual $individual): void
    {
        AuditLogger::record(
            action: 'penerima.cek_status',
            entity: 'individual',
            entityId: $individual->id,
            before: [],
            after: [],
        );
    }

    private function payload(Individual $individual): array
    {
        return [
            'profil' => ['nama' => $individual->nama, 'nik' => $individual->nik],
            'desil' => $individual->household?->desil,
            'difabel' => (bool) $individual->is_difabel,
            'disbursements' => $this->disbursements($individual),
        ];
    }

    private function disbursements(Individual $individual): array
    {
        return BansosDisbursement::query()
            ->where('individual_id', $individual->id)
            ->orderByDesc('tanggal_salur')
            ->get()
            ->map(fn (BansosDisbursement $d) => $this->disbursement($d))
            ->all();
    }

    private function disbursement(BansosDisbursement $disbursement): array
    {
        return [
            'id' => $disbursement->id,
            'program_id' => $disbursement->program_id,
            'periode' => $disbursement->periode,
            'nominal' => $disbursement->nominal,
            'status' => $this->statusValue($disbursement),
            'tanggal_salur' => optional($disbursement->tanggal_salur)->toDateString(),
        ];
    }

    private function statusValue(BansosDisbursement $disbursement): string
    {
        return $disbursement->status instanceof \BackedEnum
            ? $disbursement->status->value
            : $disbursement->status;
    }
}
