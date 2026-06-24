<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Household extends Model
{
    use HasFactory;

    protected $fillable = [
        'no_kk',
        'kelurahan_id',
        'alamat',
        'desil',
        'source_import_id',
    ];

    protected $casts = [
        'no_kk' => 'encrypted',
        'alamat' => 'encrypted',
        'desil' => 'integer',
    ];

    public function kelurahan(): BelongsTo
    {
        return $this->belongsTo(Kelurahan::class);
    }

    public function individuals(): HasMany
    {
        return $this->hasMany(Individual::class);
    }
}
