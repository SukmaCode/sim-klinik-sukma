<?php

namespace App\Modules\Clinic\Http\Requests;

use App\Modules\Clinic\Models\ServiceCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $clinicId = $this->user()?->clinic_id;
        /** @var ServiceCatalog|null $service */
        $service = $this->route('service');

        return [
            'service_code' => [
                'required',
                'string',
                'max:60',
                Rule::unique('service_catalog', 'service_code')
                    ->where('clinic_id', $clinicId)
                    ->ignore($service?->id),
            ],
            'name' => ['required', 'string', 'max:180'],
            'category' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:1000'],
            'default_price' => ['required', 'numeric', 'min:0'],
            'is_billable' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'service_code.required' => 'Kode layanan wajib diisi.',
            'service_code.unique' => 'Kode layanan sudah digunakan di klinik ini.',
            'name.required' => 'Nama layanan wajib diisi.',
            'default_price.required' => 'Tarif layanan wajib diisi.',
            'default_price.min' => 'Tarif layanan tidak boleh bernilai negatif.',
        ];
    }
}
