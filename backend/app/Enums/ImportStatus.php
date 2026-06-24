<?php

namespace App\Enums;

enum ImportStatus: string
{
    case Uploaded = 'uploaded';
    case Validating = 'validating';
    case Preview = 'preview';
    case Committed = 'committed';
    case Failed = 'failed';
}
