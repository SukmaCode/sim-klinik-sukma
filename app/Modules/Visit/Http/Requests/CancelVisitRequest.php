<?php

namespace App\Modules\Visit\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CancelVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'Alasan pembatalan kunjungan wajib diisi untuk audit.',
            'reason.min' => 'Alasan pembatalan minimal 3 karakter.',
        ];
    }
}
