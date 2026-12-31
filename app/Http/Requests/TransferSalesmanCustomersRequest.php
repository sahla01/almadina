<?php

namespace App\Http\Requests;

use App\Models\Salesman;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransferSalesmanCustomersRequest extends FormRequest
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
        /** @var Salesman $salesman */
        $salesman = $this->route('salesman');

        return [
            'customer_ids' => ['required', 'array', 'min:1', 'max:200'],
            'customer_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('customers', 'id')
                    ->where(fn ($query) => $query
                        ->where('salesman_id', $salesman->id)
                        ->where('status', 'active')),
            ],
            'target_salesman_id' => [
                'required',
                'integer',
                Rule::exists('salesmen', 'id')
                    ->where(fn ($query) => $query
                        ->where('is_active', true)),
                Rule::notIn([$salesman->id]),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer_ids.required' => 'Select at least one customer to transfer.',
            'customer_ids.min' => 'Select at least one customer to transfer.',
            'customer_ids.*.exists' => 'One or more selected customers are not assigned to this salesman.',
            'target_salesman_id.required' => 'Choose a salesman to receive the customers.',
            'target_salesman_id.exists' => 'The selected salesman is not available.',
            'target_salesman_id.not_in' => 'Choose a different salesman than the current one.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'customer_ids' => 'customers',
            'customer_ids.*' => 'customer',
            'target_salesman_id' => 'target salesman',
        ];
    }
}
