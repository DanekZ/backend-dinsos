<?php

namespace App\Http\Requests\Staff;

use App\Enums\BansosJenis;
use App\Enums\SumberDana;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class UpdateBansosProgramRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama'         => ['required', 'string', 'max:255'],
            'jenis'        => ['required', new Enum(BansosJenis::class)],
            'sumber_dana'  => ['required', new Enum(SumberDana::class)],
            'periode_mulai' => ['required', 'date'],
            'aktif'        => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'nama.required'                                      => 'Nama program wajib diisi.',
            'nama.string'                                        => 'Nama program harus berupa teks.',
            'nama.max'                                           => 'Nama program maksimal 255 karakter.',
            'jenis.required'                                     => 'Jenis bansos wajib diisi.',
            'jenis.Illuminate\\Validation\\Rules\\Enum'          => 'Jenis bansos tidak valid.',
            'sumber_dana.required'                               => 'Sumber dana wajib diisi.',
            'sumber_dana.Illuminate\\Validation\\Rules\\Enum'    => 'Sumber dana tidak valid.',
            'periode_mulai.required'                             => 'Periode mulai wajib diisi.',
            'periode_mulai.date'                                 => 'Periode mulai harus berupa tanggal yang valid.',
            'aktif.required'                                     => 'Status aktif wajib diisi.',
            'aktif.boolean'                                      => 'Status aktif harus berupa nilai benar atau salah.',
        ];
    }
}
