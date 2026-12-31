<?php

namespace App\Http\Requests\Area;

use App\Support\BranchAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAreaRequest extends FormRequest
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
                Rule::exists('countries', 'id')->where(fn ($q) => $q->where('is_active', true)),
            ],
            'branch_id' => BranchAccess::branchIdRules(),
            'name' => ['required', 'string', 'max:150'],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'country_id.required' => 'The country field is required.',
            'country_id.exists' => 'The selected country is inactive or invalid.',
            'branch_id.required' => 'The branch field is required.',
            'branch_id.exists' => 'The selected branch is inactive or invalid.',
        ];
    }
}
