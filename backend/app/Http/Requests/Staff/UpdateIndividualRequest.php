<?php

namespace App\Http\Requests\Staff;

use App\Enums\DisabilityLevel;
use App\Enums\DisabilityType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateIndividualRequest extends FormRequest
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
            'nik'                        => ['required', 'string', 'regex:/^\d{16}$/'],
            'nama'                       => ['required', 'string', 'max:255'],
            'tgl_lahir'                  => ['required', 'date'],
            'jenis_kelamin'              => ['required', Rule::in(['L', 'P'])],
            'household_id'               => ['required', 'integer', 'exists:households,id'],
            'hubungan_keluarga'          => ['nullable', 'string', 'max:100'],
            'is_difabel'                 => ['sometimes', 'boolean'],
            'disabilities'               => ['sometimes', 'array'],
            'disabilities.*.jenis'       => ['required_with:disabilities', Rule::in(array_column(DisabilityType::cases(), 'value'))],
            'disabilities.*.tingkat'     => ['required_with:disabilities', Rule::in(array_column(DisabilityLevel::cases(), 'value'))],
            'disabilities.*.keterangan'  => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nik.required'                          => 'NIK wajib diisi.',
            'nik.regex'                             => 'NIK harus terdiri dari 16 digit angka.',
            'nama.required'                         => 'Nama wajib diisi.',
            'tgl_lahir.required'                    => 'Tanggal lahir wajib diisi.',
            'tgl_lahir.date'                        => 'Tanggal lahir tidak valid.',
            'jenis_kelamin.required'                => 'Jenis kelamin wajib diisi.',
            'jenis_kelamin.in'                      => 'Jenis kelamin harus L atau P.',
            'household_id.required'                 => 'Kartu keluarga wajib dipilih.',
            'household_id.exists'                   => 'Kartu keluarga tidak ditemukan.',
            'disabilities.array'                    => 'Data disabilitas tidak valid.',
            'disabilities.*.jenis.required_with'    => 'Jenis disabilitas wajib diisi.',
            'disabilities.*.jenis.in'               => 'Jenis disabilitas tidak valid.',
            'disabilities.*.tingkat.required_with'  => 'Tingkat disabilitas wajib diisi.',
            'disabilities.*.tingkat.in'             => 'Tingkat disabilitas tidak valid.',
        ];
    }
}
