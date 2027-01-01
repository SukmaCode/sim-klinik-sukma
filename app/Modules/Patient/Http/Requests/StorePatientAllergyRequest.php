<?php

namespace App\Modules\Patient\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePatientAllergyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'allergen' => ['required', 'string', 'max:180'],
            'reaction' => ['nullable', 'string', 'max:500'],
            'severity' => ['nullable', 'string', Rule::in(['mild', 'moderate', 'severe', 'unknown'])],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'allergen.required' => 'Nama zat atau pemicu alergi wajib diisi.',
            'severity.in' => 'Tingkat keparahan alergi tidak valid.',
        ];
    }
}
