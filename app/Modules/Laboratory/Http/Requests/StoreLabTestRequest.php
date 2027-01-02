<?php

namespace App\Modules\Laboratory\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLabTestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('lab_results.validate')
            || $this->user()?->hasPermission('system.settings.manage')
            || false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $clinicId = $this->user()?->clinic_id;
        $labTestId = $this->route('labTest')?->id;

        return [
            'test_code' => [
                $labTestId ? 'sometimes' : 'required',
                'string',
                'max:60',
                Rule::unique('lab_tests', 'test_code')
                    ->where('clinic_id', $clinicId)
                    ->ignore($labTestId),
            ],
            'name' => ['required', 'string', 'max:180'],
            'specimen_type' => ['nullable', 'string', 'max:100'],
            'default_unit' => ['nullable', 'string', 'max:40'],
            'reference_range' => ['nullable', 'string', 'max:180'],
            'default_price' => ['required', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
