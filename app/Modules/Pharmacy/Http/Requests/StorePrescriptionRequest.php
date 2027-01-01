<?php

namespace App\Modules\Pharmacy\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePrescriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('prescriptions.create') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'visit_id' => ['required', 'uuid'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.medicine_id' => ['required', 'uuid'],
            'items.*.unit_id' => ['nullable', 'uuid'],
            'items.*.quantity_prescribed' => ['required', 'numeric', 'gt:0'],
            'items.*.dosage' => ['nullable', 'string', 'max:180'],
            'items.*.frequency' => ['nullable', 'string', 'max:180'],
            'items.*.duration' => ['nullable', 'string', 'max:100'],
            'items.*.instructions' => ['nullable', 'string', 'max:500'],
        ];
    }
}
