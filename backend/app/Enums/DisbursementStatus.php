<?php

namespace App\Enums;

enum DisbursementStatus: string
{
    case Disalurkan = 'disalurkan';
    case Pending = 'pending';
    case Gagal = 'gagal';
    case Dibatalkan = 'dibatalkan';
}
