<?php

namespace App\Http\Requests;

use App\Support\BranchAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateSalesmanRequest extends FormRequest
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
            'email' => ['required', 'string', 'email', 'email:rfc,filter', 'regex:/^[^@\s]+@[^@\s]+\.[a-zA-Z]{2,}$/', 'max:255', Rule::unique('users')->ignore($this->salesman->user_id)],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\d{9,15}$/', Rule::unique('users', 'phone')->ignore($this->salesman->user_id)],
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
            'password' => ['nullable', 'confirmed', Password::defaults()],
            'avatar' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
            'remove_avatar' => ['nullable', 'boolean'],
            'hire_date' => ['nullable', 'date',
    'before_or_equal:today',],
            'target_customers' => ['nullable', 'integer', 'min:0'],
            'target_catalogs' => ['nullable', 'integer', 'min:0'],
            'target_visits' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
            'weekly_routes' => ['nullable', 'array'],
            'weekly_routes.*' => ['nullable', 'integer', 'exists:routes,id'],
        ];
    }
}
