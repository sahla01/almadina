<?php

namespace App\Http\Requests\CatalogAllocation;

use App\Models\CatalogBatch;
use App\Models\Salesman;
use App\Support\BranchAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSalesmanCatalogAllocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'salesman_id' => ['required', 'integer', Rule::exists('salesmen', 'id')->where('is_active', true)],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.catalog_batch_id' => ['required', 'integer', 'distinct', Rule::exists('catalog_batches', 'id')],
            'allocations.*.quantity' => ['required', 'integer', 'min:1'],
            'allocations.*.notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'salesman_id' => 'salesman',
            'allocations' => 'catalogs',
            'allocations.*.catalog_batch_id' => 'catalog',
            'allocations.*.quantity' => 'quantity',
        ];
    }

    public function messages(): array
    {
        return [
            'allocations.*.catalog_batch_id.distinct' => 'Each catalog can only appear once per allocation.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $salesman = Salesman::query()->find($this->integer('salesman_id'));

                if (! $salesman instanceof Salesman) {
                    return;
                }

                if ($salesman->branch_id && ! BranchAccess::allows((int) $salesman->branch_id)) {
                    $validator->errors()->add('salesman_id', 'You do not have access to this salesman.');

                    return;
                }

                $batchIds = collect($this->input('allocations', []))
                    ->pluck('catalog_batch_id')
                    ->filter()
                    ->unique()
                    ->values();

                if ($batchIds->isEmpty()) {
                    return;
                }

                $batches = CatalogBatch::query()
                    ->whereIn('id', $batchIds)
                    ->get()
                    ->keyBy('id');

                foreach ($this->input('allocations', []) as $index => $row) {
                    $batch = $batches->get((int) ($row['catalog_batch_id'] ?? 0));

                    if (! $batch instanceof CatalogBatch) {
                        continue;
                    }

                    if (! BranchAccess::allows((int) $batch->branch_id)) {
                        $validator->errors()->add(
                            "allocations.{$index}.catalog_batch_id",
                            'You do not have access to this catalog.',
                        );

                        continue;
                    }

                    if ($salesman->branch_id && (int) $batch->branch_id !== (int) $salesman->branch_id) {
                        $validator->errors()->add(
                            "allocations.{$index}.catalog_batch_id",
                            'This catalog belongs to a different branch than the salesman.',
                        );
                    }

                    $remaining = $batch->available_stock - $batch->allocated_stock;
                    $quantity = (int) ($row['quantity'] ?? 0);

                    if ($quantity > $remaining) {
                        $validator->errors()->add(
                            "allocations.{$index}.quantity",
                            "Only {$remaining} unit(s) remain for this catalog.",
                        );
                    }
                }
            },
        ];
    }
}
