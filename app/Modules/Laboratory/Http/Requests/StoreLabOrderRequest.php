<?php

namespace App\Modules\Laboratory\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLabOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('lab_orders.create') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'visit_id' => ['required', 'uuid'],
            'priority' => ['nullable', Rule::in(['routine', 'urgent'])],
            'notes' => ['nullable', 'string', 'max:1000'],
            'test_ids' => ['required', 'array', 'min:1', 'max:30'],
            'test_ids.*' => ['required', 'uuid'],
        ];
    }
}
