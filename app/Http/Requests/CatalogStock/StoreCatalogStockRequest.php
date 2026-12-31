<?php

namespace App\Http\Requests\CatalogStock;

use App\Support\BranchAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCatalogStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'branch_id' => BranchAccess::branchIdRules(),
            'distribution_date' => ['required', 'date','before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.catalog_id' => ['required', 'integer', 'distinct', Rule::exists('catalogs', 'id')->where(
             fn ($query) => $query->where('status', 'active'))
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
