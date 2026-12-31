<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $type = $this->input('colour_code_type', 'numeric');
        $values = $this->input('colour_codes', []);

        if ($type === 'alphanumeric') {
            $codes = is_string($values)
                ? preg_split('/[,;\r\n]+/', $values, -1, PREG_SPLIT_NO_EMPTY)
                : (is_array($values) ? $values : []);

            $this->merge([
                'colour_codes' => array_values(array_filter(
                    array_map(fn ($code): string => strtoupper(trim((string) $code)), $codes),
                    fn (string $code): bool => $code !== ''
                )),
            ]);
        }

        $this->merge(['colour_code_type' => $type]);
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $errors = $validator->errors();

            $duplicateErrors = collect($errors->keys())
                ->filter(fn ($key) => str_starts_with($key, 'colour_codes.'))
                ->filter(fn ($key) => $errors->first($key) === 'Duplicate colour codes are not allowed.');

            if ($duplicateErrors->count() > 1) {
                foreach ($duplicateErrors->slice(1) as $key) {
                    $errors->forget($key);
                }
            }
        });
    }

    public function rules(): array
    {
        return [
            'catalog_category_id' => [
                'required',
                'integer',
                Rule::exists('catalog_categories', 'id')
                    ->where(fn ($query) => $query->where('is_active', true)),
            ],

            'name' => [
                'required',
                'string',
                'max:150',
                Rule::unique('catalogs', 'name'),
            ],

            'description' => ['nullable', 'string', 'max:2000'],

            'version' => ['nullable', 'string', 'max:50'],

            'status' => [
                'required',
                'string',
                Rule::in(['active', 'inactive', 'discontinued']),
            ],

            'image' => [
                'nullable',
                'file',
                'mimes:jpeg,jpg,png,webp',
                'max:8192',
            ],

            // Colour code type
            'colour_code_type' => [
                'required',
                Rule::in(['numeric', 'alphanumeric']),
            ],

            'total_colour_count' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'colour_codes' => [
                'required_if:colour_code_type,alphanumeric',
                'nullable',
                'array',
                'min:1',
            ],

            'colour_codes.*' => [
                'required',
                'string',
                'max:100',
                'regex:/^[a-zA-Z0-9 ]+$/',
                'distinct:ignore_case',
            ],

            'priority' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'colour_code_type.required' => 'Please select a colour code type.',
            'colour_code_type.in' => 'Please select a valid colour code type.',

            'total_colour_count.min' => 'The total colour count must be at least 1.',

            'colour_codes.required_if' => 'Please enter the colour codes.',
            'colour_codes.min' => 'Please enter at least one colour code.',
            // 'colour_codes.*.regex' => 'Colour codes may contain only letters, numbers, and spaces',
            'colour_codes.*.regex' => 'Colour codes can contain only letters, numbers, and spaces. Special characters like hyphens (-) are not allowed.',
            'colour_codes.*.distinct' => 'Duplicate colour codes are not allowed.',
        ];
    }
}
