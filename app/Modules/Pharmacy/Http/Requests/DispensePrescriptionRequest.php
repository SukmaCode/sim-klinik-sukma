<?php

namespace App\Modules\Pharmacy\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DispensePrescriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('prescriptions.dispense') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.prescription_item_id' => ['required', 'uuid'],
            'items.*.medicine_batch_id' => ['nullable', 'uuid'],
            'items.*.quantity_dispensed' => ['nullable', 'numeric', 'min:0'],
            'items.*.mark_unavailable' => ['nullable', 'boolean'],
        ];
    }
}
