<?php

namespace App\Modules\Patient\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:180'],
            'preferred_name' => ['nullable', 'string', 'max:120'],
            'nik' => ['nullable', 'digits:16'],
            'sex' => ['nullable', 'string', Rule::in(['male', 'female', 'unknown', 'not_recorded'])],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'place_of_birth' => ['nullable', 'string', 'max:120'],
            'marital_status' => ['nullable', 'string', 'max:30'],
            'occupation' => ['nullable', 'string', 'max:120'],
            'blood_type' => ['nullable', 'string', 'max:5'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'full_name.required' => 'Nama lengkap pasien wajib diisi.',
            'nik.digits' => 'NIK harus tepat 16 digit angka (atau kosongkan sementara untuk kasus darurat/bayi).',
            'sex.in' => 'Jenis kelamin tidak valid.',
            'date_of_birth.before_or_equal' => 'Tanggal lahir tidak boleh di masa depan.',
        ];
    }
}
