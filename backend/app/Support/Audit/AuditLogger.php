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

        return AuditLog::create(self::payload($user, $action, $entity, $entityId, $before, $after));
    }

    private static function payload(mixed $user, string $action, string $entity, ?int $entityId, array $before, array $after): array
    {
        return [
            'actor_sub' => self::actorSub($user),
            'actor_nik' => $user->nik_hash ?? null,
            'action' => $action,
            'entity' => $entity,
            'entity_id' => $entityId,
            'before_json' => $before,
            'after_json' => $after,
            'ip' => request()?->ip(),
            'created_at' => now(),
        ];
    }

    private static function actorSub(mixed $user): ?string
    {
        return $user?->sso_sub
            ?? ($user !== null ? (string) $user->getAuthIdentifier() : null);
    }
}
