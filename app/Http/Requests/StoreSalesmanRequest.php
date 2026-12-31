<?php

namespace App\Http\Requests;

use App\Support\BranchAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreSalesmanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $routes = $this->input('weekly_routes');

        if (! is_array($routes)) {
            return;
        }

        $normalized = [];

        foreach ($routes as $day => $routeId) {
            $normalized[(string) $day] = ($routeId === '' || $routeId === null) ? null : $routeId;
        }

        $this->merge(['weekly_routes' => $normalized]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'email:rfc,filter', 'email:rfc,filter', 'regex:/^[^@\s]+@[^@\s]+\.[a-zA-Z]{2,}$/', 'max:255', 'unique:users'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\d{9,15}$/', 'unique:users,phone'],
          'country_id' => [
    'required',
    'integer',
    Rule::exists('countries', 'id')
        ->where(fn ($query) => $query->where('is_active', true)),
],

'branch_id' => [
    ...BranchAccess::branchIdRules(),
    Rule::exists('branches', 'id')
        ->where(fn ($query) => $query->where(
            'country_id',
            $this->input('country_id')
        )),
],
            'area_ids' => ['nullable', 'array'],
            'area_ids.*' => ['integer', 'exists:areas,id'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
            'password_confirmation' => ['required', 'string', 'same:password'],
            'avatar' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
            'hire_date' => ['nullable', 'date','before_or_equal:today',],
            'target_customers' => ['nullable', 'integer', 'min:0'],
            'target_catalogs' => ['nullable', 'integer', 'min:0'],
            'target_visits' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
            'weekly_routes' => ['nullable', 'array'],
            'weekly_routes.*' => ['nullable', 'integer', 'exists:routes,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'password.required' => 'Please enter a password.',
            'password.string' => 'Password must be a valid text value.',
            'password.confirmed' => 'Passwords do not match.',
            'password_confirmation.required' => 'Please confirm the password.',
            'password_confirmation.same' => 'Passwords do not match.',
        ];
    }
}
