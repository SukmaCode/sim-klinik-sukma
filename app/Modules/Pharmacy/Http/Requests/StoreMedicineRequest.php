<?php

namespace App\Modules\Pharmacy\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMedicineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('inventory.receive')
            || $this->user()?->hasPermission('inventory.adjust')
            || false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $clinicId = $this->user()?->clinic_id;
        $medicineId = $this->route('medicine')?->id;

        return [
            'medicine_code' => [
                $medicineId ? 'sometimes' : 'required',
                'string',
                'max:60',
                Rule::unique('medicines', 'medicine_code')
                    ->where('clinic_id', $clinicId)
                    ->ignore($medicineId),
            ],
            'name' => ['required', 'string', 'max:180'],
            'generic_name' => ['nullable', 'string', 'max:180'],
            'dosage_form' => ['nullable', 'string', 'max:80'],
            'strength' => ['nullable', 'string', 'max:80'],
            'base_unit_id' => [$medicineId ? 'sometimes' : 'required', 'uuid'],
            'minimum_stock' => ['nullable', 'numeric', 'min:0'],
            'default_selling_price' => ['required', 'numeric', 'min:0'],
            'is_prescription' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
