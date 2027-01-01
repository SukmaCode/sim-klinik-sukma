<?php

namespace App\Modules\Patient\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePatientContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'contact_type' => ['required', 'string', Rule::in(['phone', 'email', 'emergency_contact', 'other'])],
            'contact_name' => ['nullable', 'string', 'max:180'],
            'contact_value' => ['required', 'string', 'max:180'],
            'relationship' => ['nullable', 'string', 'max:80'],
            'is_primary' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'contact_type.in' => 'Jenis kontak tidak valid.',
            'contact_value.required' => 'Nilai kontak (nomor telepon/email) wajib diisi.',
        ];
    }
}
