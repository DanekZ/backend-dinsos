<?php

namespace App\Http\Resources\Staff;

use App\Http\Resources\Concerns\MasksPiiForNonEditors;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffIndividualResource extends JsonResource
{
    use MasksPiiForNonEditors;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nik' => $this->piiOrMask($request, $this->nik),
            'nama' => $this->nama,
            'tgl_lahir' => $this->tgl_lahir,
            'jenis_kelamin' => $this->jenis_kelamin,
            'hubungan_keluarga' => $this->hubungan_keluarga,
            'is_difabel' => (bool) $this->is_difabel,
            'household' => $this->householdPayload($request),
            'disabilities' => StaffDisabilityResource::collection($this->whenLoaded('disabilities')),
            'source_import_id' => $this->source_import_id,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function householdPayload(Request $request): ?array
    {
        if ($this->household === null) {
            return null;
        }

        return [
            'id' => $this->household->id,
            'no_kk' => $this->piiOrMask($request, $this->household->no_kk),
            'kelurahan' => $this->kelurahanPayload(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function kelurahanPayload(): ?array
    {
        if (! $this->household->relationLoaded('kelurahan') || ! $this->household->kelurahan) {
            return null;
        }

        return ['id' => $this->household->kelurahan->id, 'nama' => $this->household->kelurahan->nama];
    }
}
