<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DataRightRequest extends Model
{
    protected $fillable = [
        'user_id',
        'nik_hash',
        'type',
        'field',
        'message',
        'status',
        'staff_note',
        'resolved_by',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'message' => 'encrypted',
            'staff_note' => 'encrypted',
            'resolved_at' => 'datetime',
        ];
    }
}
