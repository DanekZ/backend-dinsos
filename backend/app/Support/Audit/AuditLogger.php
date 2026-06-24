<?php

namespace App\Support\Audit;

use App\Models\AuditLog;

class AuditLogger
{
    public static function record(
        string $action,
        string $entity,
        ?int $entityId,
        array $before,
        array $after
    ): AuditLog {
        $user = auth()->user();

        return AuditLog::create([
            'actor_sub' => $user?->getAuthIdentifier() !== null
                ? (string) $user->getAuthIdentifier()
                : null,
            'actor_nik' => $user->nik_hash ?? null,
            'action' => $action,
            'entity' => $entity,
            'entity_id' => $entityId,
            'before_json' => $before,
            'after_json' => $after,
            'ip' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
