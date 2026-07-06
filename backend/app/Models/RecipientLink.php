<?php

namespace App\Models;

use App\Enums\LinkedVia;
use Illuminate\Database\Eloquent\Model;

class RecipientLink extends Model
{
    protected $fillable = [
        'user_id',
        'sso_sub',
        'nik_hash',
        'linked_via',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'linked_via' => LinkedVia::class,
            'verified_at' => 'datetime',
        ];
    }
}
