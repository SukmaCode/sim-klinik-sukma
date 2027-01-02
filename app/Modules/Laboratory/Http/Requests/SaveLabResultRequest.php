<?php

namespace App\Modules\Laboratory\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveLabResultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('lab_results.enter') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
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
