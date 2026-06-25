<?php

namespace App\Http\Resources\Staff;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffDisbursementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'program' => $this->program === null ? null : [
                'id' => $this->program->id,
                'nama' => $this->program->nama,
            ],
            'individual_id' => $this->individual_id,
            'household_id' => $this->household_id,
            'periode' => $this->periode,
            'nominal' => (int) $this->nominal,
            'status' => $this->status->value,
            'tanggal_salur' => $this->tanggal_salur,
            'metode' => $this->metode,
        ];
    }
}
