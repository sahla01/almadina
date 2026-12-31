<?php

namespace App\Http\Requests\CatalogStockTransfer;

use App\Models\CatalogStockTransfer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateCatalogStockTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'to_branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'transfer_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.catalog_id' => ['required', 'integer', 'distinct', Rule::exists('catalogs', 'id')],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return [
            'to_branch_id' => 'destination branch',
            'transfer_date' => 'transfer date',
            'items' => 'catalogs',
            'items.*.catalog_id' => 'catalog',
            'items.*.quantity' => 'quantity',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $transfer = $this->route('catalogStockTransfer');
                $toBranchId = (int) $this->input('to_branch_id');

                if ($transfer instanceof CatalogStockTransfer && (int) $transfer->from_branch_id === $toBranchId) {
                    $validator->errors()->add(
                        'to_branch_id',
                        'The destination branch must be different from the source branch.',
                    );
                }
            },
        ];
    }
}
