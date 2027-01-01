<?php

namespace App\Modules\Pharmacy\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('inventory.adjust') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'quantity_delta' => ['required', 'numeric', 'not_in:0'],
            'movement_type' => ['required', Rule::in(['adjustment_in', 'adjustment_out', 'expired', 'damaged', 'return_in', 'return_out'])],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }
}
