<?php

namespace App\Http\Resources\Staff;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffIndividualResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nik' => $this->nik,
            'nama' => $this->nama,
            'tgl_lahir' => $this->tgl_lahir,
            'jenis_kelamin' => $this->jenis_kelamin,
            'hubungan_keluarga' => $this->hubungan_keluarga,
            'is_difabel' => (bool) $this->is_difabel,
            'household' => $this->household === null ? null : [
                'id' => $this->household->id,
                'no_kk' => $this->household->no_kk,
                'kelurahan' => $this->household->relationLoaded('kelurahan') && $this->household->kelurahan
                    ? ['id' => $this->household->kelurahan->id, 'nama' => $this->household->kelurahan->nama]
                    : null,
            ],
            'disabilities' => StaffDisabilityResource::collection($this->whenLoaded('disabilities')),
            'source_import_id' => $this->source_import_id,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
