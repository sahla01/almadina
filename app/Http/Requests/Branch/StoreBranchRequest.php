<?php

namespace App\Http\Requests\Branch;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'country_id' => [
                'required',
                'integer',
                Rule::exists('countries', 'id')
                    ->where(fn ($query) => $query->where('is_active', true)),
            ],

            'parent_id' => [
                'nullable',
                'integer',
                Rule::exists('branches', 'id'),
            ],

            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'phone' => [
                'nullable',
                'string',
                'max:20',
                'regex:/^\+?[0-9]{7,15}$/',
                'unique:branches,phone',
            ],
            'email' => [
                'nullable',
                'string',
                'email',
                'email:rfc,filter',
                'regex:/^[^@\s]+@[^@\s]+\.[a-zA-Z]{2,}$/',
                'max:150',
                'unique:branches,email',
            ],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'country_id.required' => 'The country field is required.',
            'country_id.exists' => 'The selected country is inactive or invalid.',

            'phone.regex' => 'Please enter a valid phone number.',
            'phone.unique' => 'This phone number has already been taken.',

            'email.email' => 'Please enter a valid email address.',
            'email.regex' => 'Please enter a valid email address.',
            'email.unique' => 'This email address has already been taken.',
        ];
    }
}
