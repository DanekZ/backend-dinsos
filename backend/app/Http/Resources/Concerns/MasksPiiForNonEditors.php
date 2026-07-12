<?php

namespace App\Http\Resources\Concerns;

use App\Enums\UserRole;
use App\Support\Pii\NikMask;
use Illuminate\Http\Request;

/**
 * Role-aware PII disclosure for staff resources: admin and operator (who create
 * and edit records) receive raw national-ID numbers; every other tier (viewer)
 * receives a masked value. Keeps raw NIK/KK out of read-only responses.
 */
trait MasksPiiForNonEditors
{
    protected function isPiiEditor(Request $request): bool
    {
        $role = $request->user()?->role;

        return $role === UserRole::admin || $role === UserRole::operator;
    }

    protected function piiOrMask(Request $request, ?string $value): ?string
    {
        return $this->isPiiEditor($request) ? $value : NikMask::mask($value);
    }
}
