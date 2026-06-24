<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportRow extends Model
{
    protected $table = 'import_rows';

    protected $fillable = [
        'import_id',
        'row_no',
        'raw_json',
        'errors',
    ];

    protected $casts = [
        'raw_json' => 'array',
        'errors' => 'array',
        'row_no' => 'integer',
    ];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_id');
    }
}
