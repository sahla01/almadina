<?php

namespace App\Http\Requests\Role;

use App\Support\DashboardWidgets;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('roles.create') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('dashboard_widgets')) {
            $this->merge([
                'dashboard_widgets' => DashboardWidgets::normalize($this->input('dashboard_widgets')),
            ]);
        }
    }

    public function rules(): array
    {
        $widgetKeys = DashboardWidgets::allowed();

        return [
            'name' => ['required', 'string', 'max:100', 'unique:roles,name'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'permission_ids' => ['sometimes', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', 'exists:permissions,slug'],
            'dashboard_widgets' => ['sometimes', 'array'],
            'dashboard_widgets.*' => ['string', Rule::in($widgetKeys)],
            'clone_from_role_id' => ['nullable', 'integer', 'exists:roles,id'],
        ];
    }
}
