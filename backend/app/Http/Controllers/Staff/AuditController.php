<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'entity' => ['sometimes', 'string', 'max:100'],
            'action' => ['sometimes', 'string', 'max:100'],
            'actor_sub' => ['sometimes', 'string', 'max:255'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ], [
            'entity.string' => 'Filter entity harus berupa teks.',
            'action.string' => 'Filter action harus berupa teks.',
            'actor_sub.string' => 'Filter actor_sub harus berupa teks.',
            'per_page.integer' => 'Jumlah per halaman harus berupa angka.',
            'per_page.min' => 'Jumlah per halaman minimal 1.',
            'per_page.max' => 'Jumlah per halaman maksimal 100.',
        ]);

        $query = AuditLog::query()
            ->when(
                isset($validated['entity']),
                fn ($q) => $q->where('entity', $validated['entity'])
            )
            ->when(
                isset($validated['action']),
                fn ($q) => $q->where('action', $validated['action'])
            )
            ->when(
                isset($validated['actor_sub']),
                fn ($q) => $q->where('actor_sub', $validated['actor_sub'])
            )
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $perPage = $validated['per_page'] ?? 20;

        $paginator = $query->paginate($perPage);

        $items = $paginator->getCollection()->map(fn (AuditLog $log) => [
            'id' => $log->id,
            'actor_sub' => $log->actor_sub,
            'actor_nik' => $log->actor_nik,
            'action' => $log->action,
            'entity' => $log->entity,
            'entity_id' => $log->entity_id,
            'before_json' => $log->before_json,
            'after_json' => $log->after_json,
            'ip' => $log->ip,
            'created_at' => optional($log->created_at)->toISOString(),
        ]);

        return response()->json([
            'data' => $items->values(),
            'links' => [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'from' => $paginator->firstItem(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'to' => $paginator->lastItem(),
                'total' => $paginator->total(),
            ],
        ]);
    }
}
