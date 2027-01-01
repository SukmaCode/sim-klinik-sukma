<?php

namespace App\Modules\Patient\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MergePatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $clinicId = $this->user()?->clinic_id;

        return [
            'target_patient_id' => [
                'required',
                'uuid',
                Rule::exists('patients', 'id')->where('clinic_id', $clinicId),
            ],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'target_patient_id.required' => 'Pilih data pasien utama tujuan penggabungan.',
            'target_patient_id.exists' => 'Pasien tujuan tidak ditemukan di klinik ini.',
            'reason.required' => 'Alasan penggabungan data pasien wajib diisi untuk audit.',
            'reason.min' => 'Alasan penggabungan minimal 5 karakter.',
        ];
    }
}
