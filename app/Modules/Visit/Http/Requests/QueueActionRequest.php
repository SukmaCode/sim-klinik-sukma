<?php

namespace App\Modules\Visit\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QueueActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(['call', 'recall', 'start', 'skip', 'complete', 'cancel', 'priority_change'])],
            'notes' => ['nullable', 'string', 'max:500'],
            'priority_level' => ['nullable', 'integer', 'between:0,5'],
        ];
    }

    public function messages(): array
    {
        return [
            'action.required' => 'Pilih tindakan antrean.',
            'action.in' => 'Tindakan antrean tidak dikenali.',
        ];
    }
}
