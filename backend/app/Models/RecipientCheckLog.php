<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecipientCheckLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'nik_hash',
        'sso_sub',
        'ip',
        'success',
        'created_at',
    ];

    protected $casts = [
        'success' => 'boolean',
        'created_at' => 'datetime',
    ];
}
