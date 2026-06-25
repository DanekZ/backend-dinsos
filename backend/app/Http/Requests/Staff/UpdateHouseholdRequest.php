<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;

class UpdateHouseholdRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'no_kk' => ['required', 'string', 'regex:/^\d{16}$/'],
            'alamat' => ['required', 'string', 'max:500'],
            'kelurahan_id' => ['required', 'integer', 'exists:kelurahan,id'],
            'desil' => ['required', 'integer', 'between:1,10'],
        ];
    }

    public function messages(): array
    {
        return [
            'no_kk.required' => 'No. KK wajib diisi.',
            'no_kk.regex' => 'No. KK harus terdiri dari 16 digit angka.',
            'alamat.required' => 'Alamat wajib diisi.',
            'alamat.max' => 'Alamat maksimal 500 karakter.',
            'kelurahan_id.required' => 'Kelurahan wajib dipilih.',
            'kelurahan_id.exists' => 'Kelurahan yang dipilih tidak valid.',
            'desil.required' => 'Desil wajib diisi.',
            'desil.between' => 'Desil harus bernilai antara 1 sampai 10.',
        ];
    }
}
