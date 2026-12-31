<?php

namespace App\Http\Requests\Branch;

use App\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

   public function rules(): array
{
    return [
        'country_id' => [
            'required',
            'integer',
            Rule::exists('countries', 'id')
                ->where(fn ($query) => $query->where('is_active', true)),
        ],

        'parent_id' => [
            'nullable',
            'integer',
            Rule::exists('branches', 'id'),
            function (string $attribute, mixed $value, \Closure $fail): void {
                if (! $value) {
                    return;
                }

                /** @var Branch $branch */
                $branch = $this->route('branch');

                if ((int) $value === $branch->id) {
                    $fail('A branch cannot be its own parent.');

                    return;
                }

                $current = Branch::find($value);

                while ($current) {
                    if ($current->id === $branch->id) {
                        $fail(
                            'A branch cannot be moved under one of its own sub-branches.'
                        );

                        return;
                    }

                    $current = $current->parent_id
                        ? Branch::find($current->parent_id)
                        : null;
                }
            },
        ],

        'name' => ['required', 'string', 'max:150'],
        'address' => ['nullable', 'string', 'max:1000'],
        'city' => ['nullable', 'string', 'max:100'],
        'state' => ['nullable', 'string', 'max:100'],
        'phone' => ['nullable', 'string', 'max:30'],
        'email' => ['nullable', 'email', 'max:150'],
        'is_active' => ['boolean'],
    ];
}
}
