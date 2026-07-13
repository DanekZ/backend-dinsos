<?php

namespace App\Models;

use App\Enums\ImportJenis;
use App\Enums\ImportStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportBatch extends Model
{
    protected $table = 'imports';

    protected $fillable = [
        'file',
        'jenis',
        'uploader_id',
        'status',
        'total_rows',
        'ok_rows',
        'error_rows',
        'error_report',
        'confirm_update',
    ];

    protected $casts = [
        'jenis' => ImportJenis::class,
        'status' => ImportStatus::class,
        'total_rows' => 'integer',
        'ok_rows' => 'integer',
        'error_rows' => 'integer',
        'confirm_update' => 'boolean',
    ];

    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class, 'import_id');
    }
}
