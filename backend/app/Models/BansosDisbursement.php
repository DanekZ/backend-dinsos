<?php

namespace App\Models;

use App\Enums\DisbursementStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BansosDisbursement extends Model
{
    use HasFactory;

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
    ];

    protected $casts = [
        'status' => DisbursementStatus::class,
        'nominal' => 'integer',
        'tanggal_salur' => 'date',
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
}
