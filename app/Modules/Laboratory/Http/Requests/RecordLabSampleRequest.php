<?php

namespace App\Modules\Laboratory\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordLabSampleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('lab_results.enter') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'specimen_type' => ['required', 'string', 'max:100'],
            'status' => ['required', Rule::in(['collected', 'received', 'rejected', 'needs_recollection'])],
            'rejection_reason' => ['nullable', 'string', 'max:1000'],
            'item_ids' => ['nullable', 'array'],
            'item_ids.*' => ['uuid'],
        ];
    }
}
