<?php

namespace App\Models;

use App\Models\Concerns\BelongsToKelurahanScope;
use App\Support\Pii\NikHasher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Household extends Model
{
    use BelongsToKelurahanScope, HasFactory;

    protected $fillable = [
        'no_kk',
        'no_kk_hash',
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

    protected static function booted(): void
    {
        static::saving(function (Household $household): void {
            if ($household->no_kk !== null) {
                $household->no_kk_hash = NikHasher::hash($household->no_kk);
            }
        });
    }

    public function kelurahan(): BelongsTo
    {
        return $this->belongsTo(Kelurahan::class);
    }

    public function individuals(): HasMany
    {
        return $this->hasMany(Individual::class);
    }

    public function applyKelurahanScope(Builder $query, int $kelurahanId): void
    {
        $query->where($this->qualifyColumn('kelurahan_id'), $kelurahanId);
    }

    public function resolveKelurahanScopeId(): ?int
    {
        return $this->kelurahan_id;
    }
}
