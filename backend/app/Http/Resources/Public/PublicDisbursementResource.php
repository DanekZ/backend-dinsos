<?php

namespace App\Http\Resources\Public;

use App\Support\Pii\NameMasker;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicDisbursementResource extends JsonResource
{
    /**
     * Transform the disbursement into the public (anonymous) tier payload.
     *
     * Built by hand with ONLY non-PII keys. The recipient's nik and the
     * household no_kk/alamat are never referenced here. Per-person nominal
     * is intentionally omitted from the public tier; only status is shown.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'nama_mask' => NameMasker::mask($this->individual?->nama),
            'kelurahan' => $this->individual?->household?->kelurahan?->nama,
            'program' => $this->program?->nama,
            'jenis' => $this->program?->jenis?->value,
            'periode' => $this->periode,
            'status' => $this->status?->value,
        ];
    }
}
