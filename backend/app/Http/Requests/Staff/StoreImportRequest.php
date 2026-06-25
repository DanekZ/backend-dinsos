<?php

namespace App\Http\Requests\Staff;

use App\Enums\ImportJenis;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class StoreImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:20480'],
            'jenis' => ['required', new Enum(ImportJenis::class)],
            'mapping' => ['nullable', 'array'],
            'mapping.*' => ['string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Berkas impor wajib diunggah.',
            'file.file' => 'Berkas impor tidak valid.',
            'file.mimes' => 'Berkas impor harus berformat CSV.',
            'file.max' => 'Ukuran berkas impor maksimal 20 MB.',
            'jenis.required' => 'Jenis impor wajib diisi.',
            'jenis.Illuminate\\Validation\\Rules\\Enum' => 'Jenis impor tidak valid.',
            'mapping.array' => 'Pemetaan kolom harus berupa objek.',
        ];
    }

    public function jenis(): ImportJenis
    {
        return ImportJenis::from((string) $this->input('jenis'));
    }

    /**
     * @return array<string, string>
     */
    public function mapping(): array
    {
        /** @var array<string, string> $mapping */
        $mapping = $this->input('mapping', []);

        return $mapping;
    }
}
