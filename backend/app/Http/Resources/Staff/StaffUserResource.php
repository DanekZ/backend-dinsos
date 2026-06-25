<?php

namespace App\Http\Resources\Staff;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nama' => $this->nama,
            'email' => $this->email,
            'role' => $this->role->value,
            'kelurahan_scope_id' => $this->kelurahan_scope_id,
            'is_break_glass' => (bool) $this->is_break_glass,
            'aktif' => (bool) $this->aktif,
        ];
    }
}
