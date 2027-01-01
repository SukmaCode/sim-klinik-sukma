<?php

namespace App\Modules\MedicalRecord\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveMedicalRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('medical_records.create') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'record_type' => ['sometimes', 'required', Rule::in(['nursing_assessment', 'doctor_note', 'procedure_note', 'discharge_note', 'other'])],
            'subjective' => ['nullable', 'string', 'max:5000'],
            'objective' => ['nullable', 'string', 'max:5000'],
            'assessment' => ['nullable', 'string', 'max:5000'],
            'plan' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'diagnoses' => ['nullable', 'array', 'max:20'],
            'diagnoses.*.diagnosis_code' => ['nullable', 'string', 'max:40'],
            'diagnoses.*.coding_system' => ['nullable', 'string', 'max:40'],
            'diagnoses.*.diagnosis_name' => ['required_with:diagnoses', 'string', 'max:220'],
            'diagnoses.*.diagnosis_type' => ['nullable', Rule::in(['primary', 'secondary', 'working'])],
            'diagnoses.*.notes' => ['nullable', 'string', 'max:1000'],
            'clinical_actions' => ['nullable', 'array', 'max:20'],
            'clinical_actions.*.action_code' => ['nullable', 'string', 'max:50'],
            'clinical_actions.*.action_name' => ['required_with:clinical_actions', 'string', 'max:220'],
            'clinical_actions.*.performed_by' => ['nullable', 'uuid'],
            'clinical_actions.*.service_id' => ['nullable', 'uuid'],
            'clinical_actions.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
