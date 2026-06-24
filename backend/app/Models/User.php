<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $fillable = [
        'sso_sub',
        'nama',
        'email',
        'password',
        'role',
        'kelurahan_scope_id',
        'is_break_glass',
        'aktif',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_break_glass' => 'boolean',
            'aktif' => 'boolean',
        ];
    }

    public function kelurahanScope()
    {
        return $this->belongsTo(Kelurahan::class, 'kelurahan_scope_id');
    }
}
