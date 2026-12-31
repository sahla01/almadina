<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CatalogActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

   public function rules(): array
{
    return [
        'source' => ['required', 'in:customer,my_stock'],
        'customer_id' => ['required_if:source,customer', 'prohibited_if:source,my_stock', 'nullable', 'integer', 'exists:customers,id'],

        'return' => ['sometimes', 'array'],
        'return.*' => ['required', 'array'],
        'return.*.catalog_id' => ['required', 'integer', 'exists:catalogs,id'],
        'return.*.catalog_allocation_id' => ['nullable', 'integer', 'exists:catalog_allocations,id'],
        'return.*.quantity' => ['required', 'integer', 'min:1'],
        'return.*.notes' => ['nullable', 'string'],
        'return.*.image' => ['prohibited'],

        'damage' => ['sometimes', 'array'],
        'damage.*' => ['required', 'array'],
        'damage.*.catalog_id' => ['required', 'integer', 'exists:catalogs,id'],
        'damage.*.catalog_allocation_id' => ['nullable', 'integer', 'exists:catalog_allocations,id'],
        'damage.*.quantity' => ['required', 'integer', 'min:1'],
        'damage.*.notes' => ['nullable', 'string'],
        'damage.*.image' => ['nullable', 'array', 'max:5'],
        'damage.*.image.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],

        'loss' => ['sometimes', 'array'],
        'loss.*' => ['required', 'array'],
        'loss.*.catalog_id' => ['required', 'integer', 'exists:catalogs,id'],
        'loss.*.catalog_allocation_id' => ['nullable', 'integer', 'exists:catalog_allocations,id'],
        'loss.*.quantity' => ['required', 'integer', 'min:1'],
        'loss.*.notes' => ['nullable', 'string'],
        'loss.*.image' => ['prohibited'],
    ];
}

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $hasActivities = collect(['return', 'damage', 'loss'])->contains(
                    fn (string $key): bool => is_array($this->input($key))
                        && $this->input($key) !== [],
                );

                if (! $hasActivities) {
                    $validator->errors()->add('return', 'At least one return, damage, or loss item is required.');
                }
            },
        ];
    }
}
