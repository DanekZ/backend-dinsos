<?php

namespace App\Http\Resources\Staff;

use App\Models\ImportRow;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ImportRow
 */
class StaffImportRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'import_id' => $this->import_id,
            'row_no' => $this->row_no,
            'raw_json' => $this->raw_json,
            'errors' => $this->errors ?? [],
            'is_valid' => $this->is_valid,
        ];
    }
}
