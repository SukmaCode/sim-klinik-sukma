<?php

namespace App\Modules\Clinic\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $clinicId = $this->user()?->clinic_id;

        return [
            'practitioner_id' => [
                'required',
                'uuid',
                Rule::exists('practitioners', 'id')->where('clinic_id', $clinicId),
            ],
            'day_of_week' => ['required', 'integer', 'between:0,6'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'slot_duration_min' => ['nullable', 'integer', 'min:5', 'max:240'],
            'quota' => ['nullable', 'integer', 'min:1', 'max:500'],
            'effective_from' => ['nullable', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'practitioner_id.required' => 'Pilih dokter atau tenaga kesehatan.',
            'practitioner_id.exists' => 'Tenaga kesehatan tidak ditemukan di klinik ini.',
            'day_of_week.between' => 'Hari praktik tidak valid.',
            'start_time.required' => 'Jam mulai praktik wajib diisi.',
            'end_time.required' => 'Jam selesai praktik wajib diisi.',
            'end_time.after' => 'Jam selesai praktik harus lebih besar dari jam mulai.',
            'effective_until.after_or_equal' => 'Tanggal berakhir harus sama atau setelah tanggal mulai berlaku.',
        ];
    }
}
