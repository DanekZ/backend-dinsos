<?php

namespace App\Models;

use App\Models\Concerns\BelongsToKelurahanScope;
use App\Models\Scopes\KelurahanScope;
use App\Support\Pii\NikHasher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Individual extends Model
{
    use BelongsToKelurahanScope, HasFactory;

    protected $fillable = [
        'nik',
        'nik_hash',
        'nama',
        'tgl_lahir',
        'jenis_kelamin',
        'household_id',
        'hubungan_keluarga',
        'is_difabel',
        'source_import_id',
    ];

    protected $casts = [
        'nik' => 'encrypted',
        'is_difabel' => 'boolean',
        'tgl_lahir' => 'date',
    ];

    protected static function booted(): void
    {
        static::saving(function (Individual $individual): void {
            if ($individual->nik !== null) {
                $individual->nik_hash = NikHasher::hash($individual->nik);
            }
        });
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function disabilities(): HasMany
    {
        return $this->hasMany(Disability::class);
    }

    public function applyKelurahanScope(Builder $query, int $kelurahanId): void
    {
        $query->whereHas('household', fn (Builder $q) => $q->where('kelurahan_id', $kelurahanId));
    }

    public function resolveKelurahanScopeId(): ?int
    {
        if ($this->household_id === null) {
            return null;
        }

        return Household::withoutGlobalScope(KelurahanScope::class)
            ->whereKey($this->household_id)
            ->value('kelurahan_id');
    }
}
