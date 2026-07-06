<?php

namespace App\Http\Controllers;

use App\Models\DataRightRequest;
use App\Models\RecipientLink;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class DataRightRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $nikHash = $this->verifiedNikHash($request->user());

        if ($nikHash === null) {
            return $this->unlinkedResponse();
        }

        $paginator = $this->ownQuery($request->user(), $nikHash)->paginate(20);

        return $this->listResponse($paginator);
    }

    public function store(Request $request): JsonResponse
    {
        $nikHash = $this->verifiedNikHash($request->user());

        if ($nikHash === null) {
            return $this->unlinkedResponse();
        }

        $dataRight = DataRightRequest::create($this->storePayload($request, $nikHash));
        $this->audit('penerima.data_right_request.create', $dataRight);

        return response()->json(['data' => $this->item($dataRight)], 201);
    }

    public function staffIndex(Request $request): JsonResponse
    {
        $filters = $this->staffFilters($request);
        $paginator = $this->staffQuery($filters)->paginate($filters['per_page'] ?? 20);

        return $this->listResponse($paginator);
    }

    public function update(Request $request, DataRightRequest $dataRightRequest): JsonResponse
    {
        $before = $this->auditState($dataRightRequest);
        $dataRightRequest->update($this->updatePayload($request, $dataRightRequest));

        AuditLogger::record(
            'staff.data_right_request.update',
            'data_right_request',
            $dataRightRequest->id,
            $before,
            $this->auditState($dataRightRequest)
        );

        return response()->json(['data' => $this->item($dataRightRequest)]);
    }

    private function verifiedNikHash(User $user): ?string
    {
        return RecipientLink::query()
            ->whereNotNull('verified_at')
            ->where(fn ($q) => $q->where('user_id', $user->id)
                ->when($user->sso_sub, fn ($q) => $q->orWhere('sso_sub', $user->sso_sub)))
            ->value('nik_hash');
    }

    private function ownQuery(User $user, string $nikHash)
    {
        return DataRightRequest::query()
            ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('nik_hash', $nikHash))
            ->latest('id');
    }

    private function storePayload(Request $request, string $nikHash): array
    {
        return $this->validatedStore($request) + [
            'user_id' => $request->user()->id,
            'nik_hash' => $nikHash,
            'status' => 'submitted',
        ];
    }

    private function validatedStore(Request $request): array
    {
        return $request->validate($this->storeRules(), $this->piiMessages());
    }

    private function storeRules(): array
    {
        return [
            'type' => ['required', 'in:access,correction,objection'],
            'field' => ['required', 'in:profil,alamat,desil,difabel,bansos,lainnya'],
            'message' => ['required', 'string', 'max:500', $this->piiNumberRule()],
        ];
    }

    private function staffFilters(Request $request): array
    {
        return $request->validate([
            'status' => ['sometimes', 'in:submitted,in_review,resolved,rejected'],
            'type' => ['sometimes', 'in:access,correction,objection'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
    }

    private function staffQuery(array $filters)
    {
        return DataRightRequest::query()
            ->when(isset($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(isset($filters['type']), fn ($q) => $q->where('type', $filters['type']))
            ->latest('id');
    }

    private function updatePayload(Request $request, DataRightRequest $dataRightRequest): array
    {
        $data = $request->validate($this->updateRules(), $this->piiMessages());
        $closed = in_array($data['status'], ['resolved', 'rejected'], true);

        return [
            'status' => $data['status'],
            'staff_note' => $data['staff_note'] ?? $dataRightRequest->staff_note,
            'resolved_by' => $closed ? $request->user()->id : null,
            'resolved_at' => $closed ? now() : null,
        ];
    }

    private function updateRules(): array
    {
        return [
            'status' => ['required', 'in:in_review,resolved,rejected'],
            'staff_note' => ['sometimes', 'nullable', 'string', 'max:500', $this->piiNumberRule()],
        ];
    }

    private function piiNumberRule(): string
    {
        return 'not_regex:/\b(?:\d[\s.-]?){16}\b/';
    }

    private function listResponse(LengthAwarePaginator $paginator): JsonResponse
    {
        return response()->json([
            'data' => $paginator->getCollection()->map(fn ($item) => $this->item($item))->values(),
            'meta' => $this->meta($paginator),
        ]);
    }

    private function item(DataRightRequest $dataRight): array
    {
        return [
            'id' => $dataRight->id,
            'type' => $dataRight->type,
            'field' => $dataRight->field,
            'message' => $dataRight->message,
            'status' => $dataRight->status,
            'staff_note' => $dataRight->staff_note,
            'resolved_at' => optional($dataRight->resolved_at)->toISOString(),
            'created_at' => optional($dataRight->created_at)->toISOString(),
        ];
    }

    private function meta(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ];
    }

    private function audit(string $action, DataRightRequest $dataRight): void
    {
        AuditLogger::record($action, 'data_right_request', $dataRight->id, [], $this->auditState($dataRight));
    }

    private function auditState(DataRightRequest $dataRight): array
    {
        return [
            'type' => $dataRight->type,
            'field' => $dataRight->field,
            'status' => $dataRight->status,
        ];
    }

    private function piiMessages(): array
    {
        return [
            'message.not_regex' => 'Jangan tulis NIK/No KK lengkap di catatan.',
            'staff_note.not_regex' => 'Jangan tulis NIK/No KK lengkap di catatan.',
        ];
    }

    private function unlinkedResponse(): JsonResponse
    {
        return response()->json(['message' => 'Akun belum tertaut ke data penerima.'], 409);
    }
}
