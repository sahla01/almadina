<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer_type' => ['nullable', 'in:shop,individual'],
            'country_id' => ['required', 'exists:countries,id'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'salesman_id' => ['nullable', 'exists:users,id'],

            'name' => ['required', 'string', 'max:255'],
            'shop_name' => ['required', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],

            'phone' => ['required', 'string', 'max:20', 'unique:customers,phone'],
            'alternate_phone' => ['nullable', 'string', 'max:20', 'different:phone'],
            'email' => ['nullable', 'email', 'unique:customers,email'],
            'address' => ['required', 'string', 'max:255'],

            'route_id' => ['nullable', 'exists:routes,id'],
            'customer_group_id' => ['required', 'exists:customer_groups,id'],

            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],

            'remarks' => ['nullable', 'string'],
        ];
    }
}
