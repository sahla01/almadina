<?php

namespace App\Http\Requests;

use App\Models\Salesman;
use App\Support\BranchAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_type' => ['required', 'string', 'in:shop,individual'],
            'name' => ['nullable', 'string', 'max:255'],
            'shop_name' => ['required', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email', 'email:rfc,filter', 'regex:/^[^@\s]+@[^@\s]+\.[a-zA-Z]{2,}$/', 'max:255', Rule::unique('customers', 'email')->ignore($this->customer)],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9]{7,15}$/', Rule::unique('customers', 'phone')->ignore($this->customer)],
            'vat_number' => ['nullable', 'string', 'min:8', 'max:50', 'regex:/^[A-Za-z0-9 ]+$/'],
            'address' => ['required', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'digits_between:3,6'],
            'latitude' => ['required_if:customer_type,shop', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['required_if:customer_type,shop', 'nullable', 'numeric', 'between:-180,180'],
            'country_id' => ['required', 'integer', 'exists:countries,id'],
            'branch_id' => BranchAccess::branchIdRules(required: false),
            'area_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('areas', 'id')->where(fn ($query) => $query->where('branch_id', $this->input('branch_id'))),
            ],
            'salesman_id' => ['required', 'integer', 'exists:salesmen,id'],
            'customer_group_id' => ['required', 'integer', 'exists:customer_groups,id'],
            'route_id' => ['nullable', 'integer', 'exists:routes,id'],
            'status' => ['required', 'string', 'in:active,inactive'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'image' => ['nullable', 'bail', File::image()->max('5mb')],
        ];
    }

    public function messages(): array
    {
        return [
            'vat_number.min' => 'VAT Number must be at least 8 characters.',
            'vat_number.max' => 'VAT Number must not exceed 15 characters.',
            'vat_number.regex' => 'VAT Number may contain only letters, numbers, and spaces.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $isDirectSalesman = $this->user()?->salesman !== null;
            $salesman = $this->user()?->salesman;

            if (! $salesman && $this->filled('salesman_id')) {
                $salesman = Salesman::find($this->input('salesman_id'));
            }

            if ($salesman) {
                $assignedAreaIds = $salesman->areas()
                    ->where('is_active', true)
                    ->pluck('areas.id')
                    ->map(fn ($id): int => (int) $id)
                    ->all();

                if (! empty($assignedAreaIds)) {
                    $requestedAreaId = $this->filled('area_id') ? (int) $this->input('area_id') : null;
                    if ($requestedAreaId === null || ! in_array($requestedAreaId, $assignedAreaIds, true)) {
                        $errorMessage = $isDirectSalesman
                            ? 'The selected area is not assigned to you.'
                            : 'The selected area is not assigned to the selected salesman.';
                        $validator->errors()->add('area_id', $errorMessage);
                    }
                }
            }
        });
    }
}
