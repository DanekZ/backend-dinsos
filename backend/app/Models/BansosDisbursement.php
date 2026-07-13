<?php

namespace App\Models;

use App\Enums\DisbursementStatus;
use App\Models\Concerns\BelongsToKelurahanScope;
use App\Models\Scopes\KelurahanScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class BansosDisbursement extends Model
{
    use BelongsToKelurahanScope, HasFactory, SoftDeletes;

    protected $fillable = [
        'program_id',
        'individual_id',
        'household_id',
        'periode',
        'nominal',
        'status',
        'tanggal_salur',
        'metode',
        'source_import_id',
        'created_by',
        'approver_id',
    ];

    protected $casts = [
        'status' => DisbursementStatus::class,
        'nominal' => 'integer',
        'tanggal_salur' => 'date',
        'created_by' => 'integer',
        'approver_id' => 'integer',
    ];

    public function program(): BelongsTo
    {
        return $this->belongsTo(BansosProgram::class, 'program_id');
    }

    public function individual(): BelongsTo
    {
        return $this->belongsTo(Individual::class, 'individual_id');
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class, 'household_id');
    }

    public function applyKelurahanScope(Builder $query, int $kelurahanId): void
    {
        $query->where(function (Builder $q) use ($kelurahanId): void {
            $q->whereHas('household', fn (Builder $h) => $h->where('kelurahan_id', $kelurahanId))
                ->orWhereHas('individual.household', fn (Builder $h) => $h->where('kelurahan_id', $kelurahanId));
        });
    }

    public function resolveKelurahanScopeId(): ?int
    {
        if ($this->household_id !== null) {
            return Household::withoutGlobalScope(KelurahanScope::class)
                ->whereKey($this->household_id)
                ->value('kelurahan_id');
        }

        if ($this->individual_id !== null) {
            return Individual::withoutGlobalScope(KelurahanScope::class)
                ->whereKey($this->individual_id)
                ->first()?->resolveKelurahanScopeId();
        }

        return null;
    }
}
