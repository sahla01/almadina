<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerCatalogDamageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_id' => [
                'required',
                'integer',
                'exists:customers,id',
            ],

            'catalog_id' => [
                'required',
                'integer',
                'exists:catalogs,id',
            ],

            'catalog_batch_id' => [
                'nullable',
                'integer',
                'exists:catalog_batches,id',
            ],

            'catalog_allocation_id' => [
                'required',
                'integer',
                'exists:catalog_allocations,id',
            ],

            'type' => [
                'required',
                Rule::in([
                    'damaged',
                    'lost',
                ]),
            ],

            'image' => [
                Rule::prohibitedIf($this->input('type') === 'lost'),
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],

            'quantity' => [
                'required',
                'integer',
                'min:1',
            ],

            'notes' => [
                'nullable',
                'string',
            ],
        ];
    }
}
