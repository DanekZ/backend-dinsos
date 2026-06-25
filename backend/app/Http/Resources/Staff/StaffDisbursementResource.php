<?php

namespace App\Http\Resources\Staff;

use App\Models\BansosDisbursement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin BansosDisbursement
 */
class StaffDisbursementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'program_id' => $this->program_id,
            'program' => $this->program === null ? null : [
                'id' => $this->program->id,
                'nama' => $this->program->nama,
            ],
            'individual_id' => $this->individual_id,
            'household_id' => $this->household_id,
            'periode' => $this->periode,
            'nominal' => (int) $this->nominal,
            'status' => $this->status->value,
            'tanggal_salur' => optional($this->tanggal_salur)->toDateString(),
            'metode' => $this->metode,
            'source_import_id' => $this->source_import_id,
            'created_at' => optional($this->created_at)->toIso8601String(),
            'updated_at' => optional($this->updated_at)->toIso8601String(),
        ];
    }
}
