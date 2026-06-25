<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;

class StageImportRequest extends FormRequest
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
            'mapping.array' => 'Pemetaan kolom harus berupa objek.',
        ];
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
