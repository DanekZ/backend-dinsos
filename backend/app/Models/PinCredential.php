<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PinCredential extends Model
{
    protected $table = 'pin_credentials';

    protected $fillable = [
        'nik_hash',
        'pin',
        'failed_attempts',
        'locked_until',
    ];

    protected $hidden = [
        'pin',
    ];

    protected function casts(): array
    {
        return [
            'pin' => 'hashed',
            'failed_attempts' => 'integer',
            'locked_until' => 'datetime',
        ];
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }
}
