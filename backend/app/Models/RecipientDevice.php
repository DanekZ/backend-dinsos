<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecipientDevice extends Model
{
    protected $fillable = [
        'sso_sub',
        'fcm_token',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
        ];
    }
}
