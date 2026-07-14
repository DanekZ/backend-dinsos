<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PinCredential extends Model
{
    protected $table = 'pin_credentials';

    protected $attributes = [
        'must_change' => false,
    ];

    protected $fillable = [
        'nik_hash',
        'pin',
        'failed_attempts',
        'locked_until',
        'must_change',
        'temp_expires_at',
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
            'must_change' => 'boolean',
            'temp_expires_at' => 'datetime',
        ];
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }
}
