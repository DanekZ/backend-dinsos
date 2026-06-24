<?php

namespace App\Models;

use App\Enums\BansosJenis;
use App\Enums\SumberDana;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BansosProgram extends Model
{
    use HasFactory;

    protected $fillable = [
        'nama',
        'jenis',
        'sumber_dana',
        'periode_mulai',
        'aktif',
    ];

    protected $casts = [
        'jenis' => BansosJenis::class,
        'sumber_dana' => SumberDana::class,
        'periode_mulai' => 'date',
        'aktif' => 'boolean',
    ];

    public function disbursements(): HasMany
    {
        return $this->hasMany(BansosDisbursement::class, 'program_id');
    }
}
