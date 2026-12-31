<?php

namespace App\Modules\Auth\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $clinicId = $this->user()?->clinic_id;
        /** @var User|null $target */
        $target = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:180'],
            'username' => [
                'nullable',
                'required_without:email',
                'string',
                'max:80',
                'alpha_dash:ascii',
                Rule::unique('users', 'username')
                    ->where('clinic_id', $clinicId)
                    ->ignore($target?->id),
            ],
            'email' => [
                'nullable',
                'required_without:username',
                'email',
                'max:180',
                Rule::unique('users', 'email')
                    ->where('clinic_id', $clinicId)
                    ->ignore($target?->id),
            ],
            'phone' => ['nullable', 'string', 'max:40'],
            'password' => ['nullable', 'string', Password::min(8)],
            'role_id' => [
                'required',
                'uuid',
                Rule::exists('roles', 'id')->where('clinic_id', $clinicId),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama lengkap wajib diisi.',
            'username.required_without' => 'Isi minimal nama pengguna atau email.',
            'username.alpha_dash' => 'Nama pengguna hanya boleh huruf, angka, tanda hubung, atau garis bawah.',
            'username.unique' => 'Nama pengguna sudah digunakan di klinik ini.',
            'email.required_without' => 'Isi minimal email atau nama pengguna.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar di klinik ini.',
            'password.min' => 'Kata sandi baru minimal 8 karakter.',
            'role_id.required' => 'Pilih satu peran untuk pengguna ini.',
            'role_id.exists' => 'Peran tidak ditemukan untuk klinik ini.',
        ];
    }
}
