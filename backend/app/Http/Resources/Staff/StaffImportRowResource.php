<?php

namespace App\Http\Resources\Staff;

use App\Http\Resources\Concerns\MasksPiiForNonEditors;
use App\Models\ImportRow;
use App\Support\Pii\NikMask;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ImportRow
 */
class StaffImportRowResource extends JsonResource
{
    use MasksPiiForNonEditors;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'import_id' => $this->import_id,
            'row_no' => $this->row_no,
            'raw_json' => $this->maskRawJson($request, $this->raw_json),
            'errors' => $this->errors ?? [],
            'is_valid' => $this->is_valid,
        ];
    }

    /**
     * Mask the national-ID columns inside a raw import row for non-editors.
     *
     * @param  mixed  $raw
     * @return mixed
     */
    private function maskRawJson(Request $request, $raw)
    {
        if ($this->isPiiEditor($request) || ! is_array($raw)) {
            return $raw;
        }

        foreach (['nik', 'no_kk'] as $key) {
            if (isset($raw[$key]) && is_string($raw[$key])) {
                $raw[$key] = NikMask::mask($raw[$key]);
            }
        }

        return $raw;
    }
}
