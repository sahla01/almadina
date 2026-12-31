<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'balance_status' => ['nullable', 'string', Rule::in(['outstanding', 'no_due'])],
            'route_id' => ['nullable', 'integer', 'exists:routes,id'],
            'area_id' => ['nullable', 'integer', 'exists:areas,id'],
            'area' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array{search: string|null, balance_status: string|null, route_id: int|null, area_id: int|null, area: string|null, per_page: int}
     */
    public function filters(): array
    {
        $validated = $this->validated();

        return [
            'search' => $validated['search'] ?? null,
            'balance_status' => $validated['balance_status'] ?? null,
            'route_id' => isset($validated['route_id']) ? (int) $validated['route_id'] : null,
            'area_id' => isset($validated['area_id']) ? (int) $validated['area_id'] : null,
            'area' => isset($validated['area']) ? trim($validated['area']) : null,
            'per_page' => (int) ($validated['per_page'] ?? 15),
        ];
    }
}
