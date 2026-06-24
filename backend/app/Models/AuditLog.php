<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'actor_sub',
        'actor_nik',
        'action',
        'entity',
        'entity_id',
        'before_json',
        'after_json',
        'ip',
        'created_at',
    ];

    protected $casts = [
        'entity_id' => 'integer',
        'before_json' => 'array',
        'after_json' => 'array',
        'created_at' => 'datetime',
    ];
}
