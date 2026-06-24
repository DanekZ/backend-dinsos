<?php

namespace App\Enums;

enum DisabilityType: string
{
    case Fisik = 'fisik';
    case Netra = 'netra';
    case Rungu = 'rungu';
    case Wicara = 'wicara';
    case Intelektual = 'intelektual';
    case Mental = 'mental';
    case Ganda = 'ganda';
}
