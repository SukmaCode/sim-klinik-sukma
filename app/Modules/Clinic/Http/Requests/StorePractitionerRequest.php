<?php

namespace App\Modules\Clinic\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePractitionerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $clinicId = $this->user()?->clinic_id;
        $isUpdate = $this->route('practitioner') !== null;

        return [
            'user_id' => $isUpdate ? ['sometimes', 'uuid'] : [
                'required',
                'uuid',
                Rule::exists('users', 'id')->where('clinic_id', $clinicId),
                Rule::unique('practitioners', 'user_id'),
            ],
            'practitioner_type' => ['required', 'string', Rule::in(['doctor', 'nurse', 'pharmacist', 'laboratory', 'other'])],
            'license_number' => ['nullable', 'string', 'max:100'],
            'specialty' => ['nullable', 'string', 'max:120'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'user_id.required' => 'Pilih akun staf yang akan didaftarkan sebagai tenaga kesehatan.',
            'user_id.exists' => 'Akun staf tidak ditemukan di klinik ini.',
            'user_id.unique' => 'Akun staf ini sudah terdaftar sebagai tenaga kesehatan.',
            'practitioner_type.required' => 'Jenis tenaga kesehatan wajib dipilih.',
            'practitioner_type.in' => 'Jenis tenaga kesehatan tidak valid.',
        ];
    }
}
