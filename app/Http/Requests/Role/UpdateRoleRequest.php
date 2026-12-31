<?php

namespace App\Http\Requests\Role;

use App\Support\DashboardWidgets;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('roles.update') ?? false;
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
        $role = $this->route('role');
        $widgetKeys = DashboardWidgets::allowed();

        return [
            'name' => ['sometimes', 'string', 'max:100', Rule::unique('roles', 'name')->ignore($role?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'permission_ids' => ['sometimes', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', 'exists:permissions,slug'],
            'dashboard_widgets' => ['sometimes', 'array'],
            'dashboard_widgets.*' => ['string', Rule::in($widgetKeys)],
        ];
    }
}
