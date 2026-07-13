<?php

namespace App\Support\Pii;

class NikMask
{
    /**
     * Partially mask a NIK / KK number, keeping the first 6 and last 4 digits
     * (mirrors the frontend maskNik so masked values read the same everywhere).
     * Values shorter than 8 chars are returned unchanged (nothing meaningful to hide).
     */
    public static function mask(?string $value): ?string
    {
        if ($value === null || strlen($value) <= 10) {
            return $value;
        }

        return substr($value, 0, 6).str_repeat('*', strlen($value) - 10).substr($value, -4);
    }
}
