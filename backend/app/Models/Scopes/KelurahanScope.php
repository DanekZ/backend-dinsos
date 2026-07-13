<?php

namespace App\Models\Scopes;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Tenant isolation keyed on the authenticated staff user's kelurahan_scope_id.
 *
 * A staff user whose kelurahan_scope_id is set only ever sees rows belonging to
 * that kelurahan. A null scope — or any non-staff / unauthenticated / queued
 * caller — is treated as HQ / city-wide and receives no constraint, which
 * preserves the existing public, penerima (cek-status) and import-commit paths.
 *
 * The per-model WHERE is delegated to the model (direct column vs. relation)
 * via App\Models\Concerns\BelongsToKelurahanScope.
 */
class KelurahanScope implements Scope
{
    /**
     * When false, the model saving() write-guard is skipped. The import commit
     * runs the guard's job itself (uploaderScopeId, sourced from the batch
     * uploader) — under a sync queue the request-based guard would otherwise
     * fire from a DIFFERENT scope source and reject legitimate rows.
     */
    public static bool $enforceWriteGuard = true;

    public function apply(Builder $builder, Model $model): void
    {
        $scopeId = self::activeScopeId();

        if ($scopeId === null) {
            return;
        }

        $model->applyKelurahanScope($builder, $scopeId);
    }

    /**
     * The active tenant's kelurahan_scope_id, or null for HQ / city-wide
     * (null scope, non-staff principal, or no authenticated user at all).
     */
    public static function activeScopeId(): ?int
    {
        $user = request()->user();

        if (! $user instanceof User || ! $user->role?->isStaff()) {
            return null;
        }

        return $user->kelurahan_scope_id;
    }
}
