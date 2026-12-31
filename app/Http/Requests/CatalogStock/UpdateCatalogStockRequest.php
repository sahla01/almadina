<?php

namespace App\Http\Requests\CatalogStock;

use App\Models\CatalogStock;
use App\Support\BranchAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCatalogStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        $stock = $this->route('catalogStock');

        if (! $stock instanceof CatalogStock) {
            return false;
        }

        return $stock->branch_id === null || BranchAccess::allows((int) $stock->branch_id);
    }

   public function rules(): array
{
    return [
        'branch_id' => BranchAccess::branchIdRules(),
        'distribution_date' => ['required', 'date', 'before_or_equal:today'],
        'notes' => ['nullable', 'string', 'max:2000'],
        'items' => ['required', 'array', 'min:1'],
        'items.*.id' => [
            'nullable',
            'integer',
            Rule::exists('catalog_batches', 'id')->where(
                fn ($query) => $query->where('catalog_stock_id', $this->route('catalogStock')?->id),
            ),
        ],
        'items.*.catalog_id' => ['required', 'integer', 'distinct', Rule::exists('catalogs', 'id')
            ->where(fn ($query) => $query->where('status', 'active')),],
        'items.*.quantity' => ['required', 'integer', 'min:1'],
    ];
}

public function attributes(): array
{
    return [
        'branch_id' => 'branch',
        'distribution_date' => 'stock date',
        'items' => 'catalogs',
        'items.*.catalog_id' => 'catalog',
        'items.*.quantity' => 'quantity',
    ];
}
}
