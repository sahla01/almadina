<?php

namespace App\Http\Requests\CatalogAllocation;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCatalogAllocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'catalog_batch_id' => ['required', 'integer', Rule::exists('catalog_batches', 'id')],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.salesman_id' => ['required', 'integer', 'distinct', Rule::exists('salesmen', 'id')],
            'allocations.*.quantity' => ['required', 'integer', 'min:1'],
            'allocations.*.notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'catalog_batch_id' => 'batch',
            'allocations.*.salesman_id' => 'salesman',
            'allocations.*.quantity' => 'quantity',
        ];
    }

    public function messages(): array
    {
        return [
            'allocations.*.salesman_id.distinct' => 'Each salesman can only appear once per allocation.',
        ];
    }
}
