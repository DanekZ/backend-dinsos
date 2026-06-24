<?php

namespace App\Enums;

enum UserRole: string
{
    case admin = 'admin';
    case operator = 'operator';
    case viewer = 'viewer';
}
