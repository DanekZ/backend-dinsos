<?php

namespace App\Http\Resources\Staff;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffHouseholdResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'no_kk' => $this->no_kk,
            'alamat' => $this->alamat,
            'kelurahan' => $this->whenLoaded('kelurahan', fn () => [
                'id' => $this->kelurahan->id,
                'nama' => $this->kelurahan->nama,
            ], $this->kelurahan_id === null ? null : [
                'id' => $this->kelurahan_id,
                'nama' => optional($this->kelurahan)->nama,
            ]),
            'desil' => $this->desil,
            'source_import_id' => $this->source_import_id,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
