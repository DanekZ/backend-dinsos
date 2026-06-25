<?php

namespace App\Http\Requests\Staff;

use App\Enums\DisbursementStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class UpdateBansosDisbursementRequest extends FormRequest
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
            'program_id' => ['sometimes', 'integer', Rule::exists('bansos_programs', 'id')],
            'individual_id' => ['sometimes', 'nullable', 'integer', Rule::exists('individuals', 'id')],
            'household_id' => ['sometimes', 'nullable', 'integer', Rule::exists('households', 'id')],
            'periode' => ['sometimes', 'string', 'max:20'],
            'nominal' => ['sometimes', 'integer', 'min:0'],
            'status' => ['sometimes', new Enum(DisbursementStatus::class)],
            'tanggal_salur' => ['sometimes', 'nullable', 'date'],
            'metode' => ['sometimes', 'nullable', 'string', 'max:50'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'program_id.exists' => 'Program bansos tidak ditemukan.',
            'individual_id.exists' => 'Data individu penerima tidak ditemukan.',
            'household_id.exists' => 'Data keluarga penerima tidak ditemukan.',
            'nominal.integer' => 'Nominal penyaluran harus berupa angka.',
            'nominal.min' => 'Nominal penyaluran tidak boleh kurang dari nol.',
            'status.Illuminate\\Validation\\Rules\\Enum' => 'Status penyaluran tidak valid.',
            'tanggal_salur.date' => 'Tanggal salur harus berupa tanggal yang valid.',
        ];
    }
}
