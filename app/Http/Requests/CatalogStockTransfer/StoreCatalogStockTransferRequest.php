<?php

namespace App\Http\Requests\CatalogStockTransfer;

use App\Support\BranchAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreCatalogStockTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from_branch_id' => BranchAccess::branchIdRules(),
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
            'from_branch_id' => 'source branch',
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
                $fromBranchId = (int) $this->input('from_branch_id');
                $toBranchId = (int) $this->input('to_branch_id');

                if ($fromBranchId > 0 && $fromBranchId === $toBranchId) {
                    $validator->errors()->add(
                        'to_branch_id',
                        'The destination branch must be different from the source branch.',
                    );
                }
            },
        ];
    }
}
