<?php

namespace App\Enums;

enum UserRole: string
{
    case admin = 'admin';
    case operator = 'operator';
    case viewer = 'viewer';
    case penerima = 'penerima';

    /**
     * Staff roles get access to the /api/staff/* surface.
     * Penerima is a citizen principal and is NOT staff.
     */
    public function isStaff(): bool
    {
        return match ($this) {
            self::admin, self::operator, self::viewer => true,
            self::penerima => false,
        };
    }
}
