<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StoreBansosDisbursementRequest;
use App\Http\Requests\Staff\UpdateBansosDisbursementRequest;
use App\Enums\DisbursementStatus;
use App\Http\Resources\Staff\StaffDisbursementResource;
use App\Models\BansosDisbursement;
use App\Models\Scopes\KelurahanScope;
use App\Services\PublicPortal\PublicAggregateCache;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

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
        $data = $request->validated();
        // F-006: creation is always 'pending' (client status ignored); the maker
        // is recorded. Only update() can advance status via the state-machine.
        $data['status'] = DisbursementStatus::Pending;
        $data['created_by'] = $request->user()?->id;

        if ($this->duplicateExists($data)) {
            throw $this->duplicateError();
        }

        $disbursement = BansosDisbursement::create($data);
        $disbursement->loadMissing('program');

        AuditLogger::record('disbursement.create', 'BansosDisbursement', $disbursement->id, [], $this->snapshot($disbursement));
        app(PublicAggregateCache::class)->forgetAll();

        return (new StaffDisbursementResource($disbursement))->response()->setStatusCode(201);
    }

    public function update(UpdateBansosDisbursementRequest $request, BansosDisbursement $disbursement): StaffDisbursementResource
    {
        $disbursement->loadMissing('program');
        $data = $request->validated();
        $this->guardStatusTransition($request, $disbursement, $data);

        $before = $this->snapshot($disbursement);
        $disbursement->update($data);
        $disbursement->refresh();

        AuditLogger::record('disbursement.update', 'BansosDisbursement', $disbursement->id, $before, $this->snapshot($disbursement));
        app(PublicAggregateCache::class)->forgetAll();

        return new StaffDisbursementResource($disbursement);
    }

    public function destroy(BansosDisbursement $disbursement): JsonResponse
    {
        // F-014: a settled ('disalurkan') payout is a ledger row — cancel via the
        // state-machine, never delete. Non-terminal rows soft-delete.
        if ($disbursement->status === DisbursementStatus::Disalurkan) {
            throw ValidationException::withMessages([
                'status' => 'Penyaluran yang sudah disalurkan tidak dapat dihapus.',
            ]);
        }

        $id = $disbursement->id;
        $before = $this->snapshot($disbursement);
        $disbursement->delete();

        AuditLogger::record('disbursement.delete', 'BansosDisbursement', $id, $before, []);
        app(PublicAggregateCache::class)->forgetAll();

        return response()->json(['message' => 'Data penyaluran berhasil dihapus.']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function duplicateExists(array $data): bool
    {
        $base = BansosDisbursement::withoutGlobalScope(KelurahanScope::class)
            ->where('program_id', $data['program_id'])
            ->where('periode', $data['periode']);

        if (! empty($data['individual_id'])) {
            return (clone $base)->where('individual_id', $data['individual_id'])->exists();
        }

        return ! empty($data['household_id'])
            && (clone $base)->whereNull('individual_id')->where('household_id', $data['household_id'])->exists();
    }

    private function duplicateError(): ValidationException
    {
        return ValidationException::withMessages([
            'periode' => 'Penyaluran untuk penerima, program, dan periode ini sudah tercatat.',
        ]);
    }

    /**
     * F-006 state-machine + maker-checker.
     *
     * @param  array<string, mixed>  $data
     */
    private function guardStatusTransition(Request $request, BansosDisbursement $disbursement, array &$data): void
    {
        if (! array_key_exists('status', $data)) {
            return;
        }

        $next = $data['status'] instanceof DisbursementStatus
            ? $data['status']
            : DisbursementStatus::from((string) $data['status']);

        if (! $disbursement->status->canTransitionTo($next)) {
            throw ValidationException::withMessages([
                'status' => "Transisi status dari '{$disbursement->status->value}' ke '{$next->value}' tidak diizinkan.",
            ]);
        }

        $this->applyMakerChecker($request, $disbursement, $next, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function applyMakerChecker(Request $request, BansosDisbursement $disbursement, DisbursementStatus $next, array &$data): void
    {
        // Only the pending -> disalurkan approval step requires a distinct approver.
        if ($next !== DisbursementStatus::Disalurkan || $disbursement->status === DisbursementStatus::Disalurkan) {
            return;
        }

        $approverId = $request->user()?->id;

        if ($disbursement->created_by !== null && (int) $disbursement->created_by === (int) $approverId) {
            throw ValidationException::withMessages([
                'status' => 'Penyaluran harus disetujui petugas yang berbeda dari pembuatnya (maker-checker).',
            ]);
        }

        $data['approver_id'] = $approverId;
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
