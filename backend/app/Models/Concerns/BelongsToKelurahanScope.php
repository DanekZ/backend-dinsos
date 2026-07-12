<?php

namespace App\Models\Concerns;

use App\Models\Scopes\KelurahanScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Applies kelurahan tenant isolation to a model:
 *  - a global scope constrains every read (index) and every route-model-bound
 *    lookup, so show/update/destroy resolve to 404 for out-of-scope ids; and
 *  - a saving guard rejects writes (store/update) whose target kelurahan is
 *    outside the caller's scope — e.g. relocating a household to another
 *    kelurahan, or assigning an out-of-scope household_id / beneficiary.
 *
 * Enforcement only engages for a staff user with a non-null kelurahan_scope_id
 * (see KelurahanScope::activeScopeId). HQ (null scope), non-staff, unauthenticated
 * and queued-job callers are unconstrained. Each model supplies its own
 * kelurahan derivation.
 */
trait BelongsToKelurahanScope
{
    public static function bootBelongsToKelurahanScope(): void
    {
        static::addGlobalScope(new KelurahanScope());

        static::saving(function (Model $model): void {
            if (! KelurahanScope::$enforceWriteGuard) {
                return;
            }

            $scopeId = KelurahanScope::activeScopeId();

            if ($scopeId === null) {
                return;
            }

            if ($model->resolveKelurahanScopeId() !== $scopeId) {
                throw new AuthorizationException('Aksi di luar wilayah kelurahan Anda ditolak.');
            }
        });
    }

    /**
     * Constrain a query to a single kelurahan for the global read scope.
     */
    abstract public function applyKelurahanScope(Builder $query, int $kelurahanId): void;

    /**
     * The kelurahan_id this record belongs to, resolved ignoring the global
     * scope so a cross-tenant write target is detectable. Null means the record
     * has no kelurahan (only reachable / writable by HQ).
     */
    abstract public function resolveKelurahanScopeId(): ?int;
}
