<?php

namespace App\Http\Resources\Staff;

use App\Models\ImportBatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ImportBatch
 */
class StaffImportBatchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'file' => $this->file,
            'jenis' => $this->jenis->value,
            'status' => $this->status->value,
            'uploader_id' => $this->uploader_id,
            'total_rows' => $this->total_rows,
            'ok_rows' => $this->ok_rows,
            'error_rows' => $this->error_rows,
            'error_report' => $this->error_report,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
