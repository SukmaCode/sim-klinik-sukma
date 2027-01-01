<?php

namespace App\Modules\MedicalRecord\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreVitalSignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('medical_records.create') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'systolic_mmhg' => ['nullable', 'numeric', 'gt:0', 'max:400'],
            'diastolic_mmhg' => ['nullable', 'numeric', 'gt:0', 'max:300'],
            'heart_rate_bpm' => ['nullable', 'numeric', 'gt:0', 'max:300'],
            'respiratory_rate' => ['nullable', 'numeric', 'gt:0', 'max:120'],
            'temperature_c' => ['nullable', 'numeric', 'between:25,45'],
            'oxygen_saturation' => ['nullable', 'numeric', 'between:0,100'],
            'weight_kg' => ['nullable', 'numeric', 'gt:0', 'max:500'],
            'height_cm' => ['nullable', 'numeric', 'gt:0', 'max:300'],
            'pain_scale' => ['nullable', 'integer', 'between:0,10'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
