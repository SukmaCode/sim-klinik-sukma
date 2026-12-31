<?php

namespace App\Http\Requests\Settings;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:180'],

            'email' => [
                'nullable',
                'string',
                'lowercase',
                'email',
                'max:180',
                Rule::unique(User::class)
                    ->where('clinic_id', $this->user()->clinic_id)
                    ->ignore($this->user()->id),
            ],
        ];
    }
}
