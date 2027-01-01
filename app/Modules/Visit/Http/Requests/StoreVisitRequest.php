<?php

namespace App\Modules\Visit\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $clinicId = $this->user()?->clinic_id;

        return [
            'patient_id' => [
                'required',
                'uuid',
                Rule::exists('patients', 'id')->where('clinic_id', $clinicId),
            ],
            'queue_type_id' => [
                'required',
                'uuid',
                Rule::exists('queue_types', 'id')->where('clinic_id', $clinicId),
            ],
            'service_id' => [
                'nullable',
                'uuid',
                Rule::exists('service_catalog', 'id')->where('clinic_id', $clinicId),
            ],
            'primary_practitioner_id' => [
                'nullable',
                'uuid',
                Rule::exists('practitioners', 'id')->where('clinic_id', $clinicId),
            ],
            'registration_type' => ['nullable', 'string', Rule::in(['walk_in', 'appointment'])],
            'payment_guarantee' => ['required', 'string', 'max:30'],
            'priority_level' => ['nullable', 'integer', 'between:0,5'],
            'chief_complaint' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'patient_id.required' => 'Pilih pasien yang akan didaftarkan kunjungannya.',
            'patient_id.exists' => 'Data pasien tidak ditemukan di klinik ini.',
            'queue_type_id.required' => 'Pilih poli atau jenis antrean tujuan.',
            'queue_type_id.exists' => 'Jenis antrean tidak ditemukan di klinik ini.',
            'payment_guarantee.required' => 'Pilih penjamin atau metode pembayaran kunjungan.',
        ];
    }
}
