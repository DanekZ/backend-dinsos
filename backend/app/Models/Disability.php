<?php

namespace App\Models;

use App\Enums\DisabilityLevel;
use App\Enums\DisabilityType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Disability extends Model
{
    use HasFactory;

    protected $fillable = [
        'individual_id',
        'jenis',
        'tingkat',
        'keterangan',
    ];

    protected $casts = [
        'jenis' => DisabilityType::class,
        'tingkat' => DisabilityLevel::class,
    ];

    public function individual(): BelongsTo
    {
        return $this->belongsTo(Individual::class);
    }
}
