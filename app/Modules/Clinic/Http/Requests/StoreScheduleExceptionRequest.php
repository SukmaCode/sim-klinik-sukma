<?php

namespace App\Modules\Clinic\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreScheduleExceptionRequest extends FormRequest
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
            'exception_date' => ['required', 'date'],
            'exception_type' => ['required', 'string', Rule::in(['unavailable', 'custom_hours'])],
            'start_time' => ['nullable', 'required_if:exception_type,custom_hours', 'date_format:H:i'],
            'end_time' => ['nullable', 'required_if:exception_type,custom_hours', 'date_format:H:i', 'after:start_time'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'practitioner_id.required' => 'Pilih dokter atau tenaga kesehatan.',
            'exception_date.required' => 'Tanggal pengecualian wajib diisi.',
            'exception_type.in' => 'Jenis pengecualian tidak valid.',
            'start_time.required_if' => 'Jam mulai wajib diisi untuk jam praktik khusus.',
            'end_time.required_if' => 'Jam selesai wajib diisi untuk jam praktik khusus.',
            'end_time.after' => 'Jam selesai harus lebih besar dari jam mulai.',
        ];
    }
}
