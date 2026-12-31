<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Support\BranchAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('users.create') ?? false;
    }

    public function rules(): array
    {
        $assignable = Role::query()->exists()
            ? Role::assignableRoleNames()
            : UserRole::assignableRoles();

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'phone' => [
                'nullable',
                'string',
                'max:16',
                'regex:/^\+?\d{9,15}$/',
                Rule::unique('users', 'phone'),
            ],
            'role' => ['required', 'string', Rule::in($assignable)],
            'country_id' => ['nullable', 'integer', 'exists:countries,id'],
            // Super Admin is not assignable here; all staff users must have branch access.
            'branch_ids' => ['required', 'array', 'min:1'],
            'branch_ids.*' => ['integer', 'distinct', 'exists:branches,id'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'is_active' => ['boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $branchIds = collect($this->input('branch_ids', []))
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            $countryId = (int) $this->input('country_id');

            $actor = $this->user();

            if (! $actor instanceof User) {
                return;
            }

            // If a specific country is selected,
            // all selected branches must belong to that country.
            // country_id = null means "All", so this check is skipped.
            if ($countryId && ! empty($branchIds)) {
                $invalidBranchExists = Branch::query()
                    ->whereIn('id', $branchIds)
                    ->where('country_id', '!=', $countryId)
                    ->exists();

                if ($invalidBranchExists) {
                    $validator->errors()->add(
                        'branch_ids',
                        'Selected branches must belong to the selected country.'
                    );
                }
            }

            // Check branch access
            foreach ($branchIds as $branchId) {
                if (! BranchAccess::allows($branchId, $actor)) {
                    $validator->errors()->add(
                        'branch_ids',
                        'You cannot assign a branch outside your access.'
                    );
                    break;
                }
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function validated($key = null, $default = null): mixed
    {
        $data = parent::validated($key, $default);

        if ($key !== null) {
            return $data;
        }

        $branchIds = collect($data['branch_ids'] ?? [])
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $data['branch_ids'] = $branchIds;
        $data['branch_id'] = $branchIds[0] ?? null;

        return $data;
    }
}
