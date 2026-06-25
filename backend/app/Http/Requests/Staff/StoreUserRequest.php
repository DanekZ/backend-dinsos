<?php

namespace App\Http\Requests\Staff;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class StoreUserRequest extends FormRequest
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
            'nama' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', new Enum(UserRole::class)],
            'password' => ['nullable', 'string', 'min:8'],
            'aktif' => ['sometimes', 'boolean'],
            'kelurahan_scope_id' => ['nullable', 'integer', Rule::exists('kelurahan', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama.required' => 'Nama wajib diisi.',
            'nama.max' => 'Nama maksimal 255 karakter.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah digunakan.',
            'role.required' => 'Peran wajib diisi.',
            'role.Illuminate\\Validation\\Rules\\Enum' => 'Peran yang dipilih tidak valid.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'aktif.boolean' => 'Status aktif tidak valid.',
            'kelurahan_scope_id.exists' => 'Kelurahan yang dipilih tidak ditemukan.',
        ];
    }
}
