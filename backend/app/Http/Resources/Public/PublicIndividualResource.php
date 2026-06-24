<?php

namespace App\Http\Resources\Public;

use App\Support\Pii\NameMasker;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicIndividualResource extends JsonResource
{
    /**
     * Transform the individual into the public (anonymous) tier payload.
     *
     * Built by hand with ONLY non-PII keys. Never spread the model and
     * never call parent::toArray() — PII (nik, no_kk, alamat, tgl_lahir)
     * must be structurally impossible to leak from this tier.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'nama_mask' => NameMasker::mask($this->nama),
            'kelurahan' => $this->household?->kelurahan?->nama,
            'is_difabel' => (bool) $this->is_difabel,
        ];
    }
}
