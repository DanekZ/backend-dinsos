<?php

namespace App\Http\Requests\Staff;

use App\Enums\DisbursementStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class StoreBansosDisbursementRequest extends FormRequest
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
        $max = (int) config('dinsos.disbursement_max_nominal');
        $nominal = ['required', 'integer', 'min:1'];
        if ($max > 0) {
            $nominal[] = 'max:'.$max;
        }

        return [
            'program_id' => ['required', 'integer', Rule::exists('bansos_programs', 'id')],
            'individual_id' => ['nullable', 'required_without:household_id', 'integer', Rule::exists('individuals', 'id')],
            'household_id' => ['nullable', 'required_without:individual_id', 'integer', Rule::exists('households', 'id')],
            'periode' => ['required', 'string', 'max:20'],
            'nominal' => $nominal,
            'status' => ['required', new Enum(DisbursementStatus::class)],
            'tanggal_salur' => ['nullable', 'date'],
            'metode' => ['nullable', 'string', 'max:50'],
            'source_import_id' => ['nullable', 'integer', Rule::exists('imports', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'program_id.required' => 'Program bansos wajib dipilih.',
            'program_id.exists' => 'Program bansos tidak ditemukan.',
            'individual_id.required_without' => 'Penerima individu wajib diisi jika keluarga penerima kosong.',
            'individual_id.exists' => 'Data individu penerima tidak ditemukan.',
            'household_id.required_without' => 'Keluarga penerima wajib diisi jika individu penerima kosong.',
            'household_id.exists' => 'Data keluarga penerima tidak ditemukan.',
            'periode.required' => 'Periode penyaluran wajib diisi.',
            'nominal.required' => 'Nominal penyaluran wajib diisi.',
            'nominal.integer' => 'Nominal penyaluran harus berupa angka.',
            'nominal.min' => 'Nominal penyaluran tidak boleh kurang dari nol.',
            'status.required' => 'Status penyaluran wajib diisi.',
            'status.Illuminate\\Validation\\Rules\\Enum' => 'Status penyaluran tidak valid.',
            'tanggal_salur.date' => 'Tanggal salur harus berupa tanggal yang valid.',
        ];
    }
}
