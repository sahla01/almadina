<?php

namespace App\Http\Requests\ActivityLog;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PurgeActivityLogsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'mode' => ['required', 'string', Rule::in(['selected', 'older_than', 'filtered', 'all'])],
            'ids' => ['required_if:mode,selected', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct', 'exists:user_activity_logs,id'],
            'older_than_days' => ['required_if:mode,older_than', 'integer', 'min:1', 'max:3650'],
            'confirm' => [
                Rule::requiredIf(fn () => in_array($this->input('mode'), ['all', 'filtered'], true)),
                'nullable',
                'string',
                Rule::in(['DELETE']),
            ],
            // Optional filters for "filtered" mode (same as list filters).
            'search' => ['nullable', 'string', 'max:255'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'log_name' => ['nullable', 'string', 'max:100'],
            'event' => ['nullable', 'string', 'max:100'],
            'source' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'string', 'max:50'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'country_id' => ['nullable', 'integer', 'exists:countries,id'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'device_type' => ['nullable', 'string', 'max:50'],
            'platform' => ['nullable', 'string', 'max:50'],
            'only_failed' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'confirm.in' => 'Type DELETE to confirm permanent removal.',
            'confirm.required' => 'Type DELETE to confirm permanent removal.',
            'ids.required_if' => 'Select at least one activity log to remove.',
            'older_than_days.required_if' => 'Specify how many days of history to keep.',
        ];
    }
}
