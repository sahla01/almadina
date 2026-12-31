<?php

namespace App\Http\Requests\CatalogCategory;

use App\Models\CatalogCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCatalogCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'parent_id' => [
                'nullable', 'integer', Rule::exists('catalog_categories', 'id'),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $value) {
                        return;
                    }

                    /** @var CatalogCategory $category */
                    $category = $this->route('catalogCategory');

                    if ((int) $value === $category->id) {
                        $fail('A category cannot be its own parent.');

                        return;
                    }

                    $current = CatalogCategory::find($value);

                    while ($current) {
                        if ($current->id === $category->id) {
                            $fail('A category cannot be moved under one of its own subcategories.');

                            return;
                        }

                        $current = $current->parent_id ? CatalogCategory::find($current->parent_id) : null;
                    }
                },
            ],
            'is_active' => ['boolean'],
        ];
    }
}
