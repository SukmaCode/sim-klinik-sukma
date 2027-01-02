<?php

namespace App\Modules\Laboratory\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CorrectLabResultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('lab_results.validate') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'correction_reason' => ['required', 'string', 'min:5', 'max:1000'],
            'result_text' => ['nullable', 'string', 'max:2000'],
            'result_numeric' => ['nullable', 'numeric'],
            'result_unit' => ['nullable', 'string', 'max:40'],
            'reference_min' => ['nullable', 'numeric'],
            'reference_max' => ['nullable', 'numeric'],
            'qualitative_flag' => ['nullable', Rule::in(['normal', 'low', 'high', 'critical', 'abnormal'])],
            'interpretation' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
