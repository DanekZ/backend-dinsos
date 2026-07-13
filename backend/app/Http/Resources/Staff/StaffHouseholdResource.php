<?php

namespace App\Http\Resources\Staff;

use App\Http\Resources\Concerns\MasksPiiForNonEditors;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffHouseholdResource extends JsonResource
{
    use MasksPiiForNonEditors;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'no_kk' => $this->piiOrMask($request, $this->no_kk),
            'alamat' => $this->alamat,
            'kelurahan_id' => $this->kelurahan_id,
            'desil' => $this->desil,
            'source_import_id' => $this->source_import_id,
            'kelurahan' => $this->whenLoaded('kelurahan', fn () => [
                'id' => $this->kelurahan->id,
                'nama' => $this->kelurahan->nama,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
