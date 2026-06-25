<?php

namespace App\Http\Requests\Staff;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class UpdateUserRequest extends FormRequest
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
        $userId = $this->route('user')?->id;

        return [
            'nama' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($userId),
            ],
            'role' => ['sometimes', 'required', new Enum(UserRole::class)],
            'password' => ['sometimes', 'nullable', 'string', 'min:8'],
            'aktif' => ['sometimes', 'boolean'],
            'kelurahan_scope_id' => ['sometimes', 'nullable', 'integer', Rule::exists('kelurahan', 'id')],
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
