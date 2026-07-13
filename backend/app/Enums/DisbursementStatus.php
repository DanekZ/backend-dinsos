<?php

namespace App\Enums;

enum DisbursementStatus: string
{
    case Disalurkan = 'disalurkan';
    case Pending = 'pending';
    case Gagal = 'gagal';
    case Dibatalkan = 'dibatalkan';

    /**
     * Legal server-side status transitions (F-006). Only 'pending' may advance;
     * disalurkan/gagal/dibatalkan are terminal. Re-selecting the same status is
     * a no-op (allowed so other fields can be edited without a status change).
     * Fail-closed default covers any future case.
     */
    public function canTransitionTo(self $to): bool
    {
        if ($this === $to) {
            return true;
        }

        return match ($this) {
            self::Pending => in_array($to, [self::Disalurkan, self::Gagal, self::Dibatalkan], true),
            default => false,
        };
    }
}
