<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSalesmanWeeklyRoutesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $routes = $this->input('weekly_routes', []);

        if (! is_array($routes)) {
            return;
        }

        $normalized = [];

        foreach ($routes as $day => $routeId) {
            $normalized[(string) $day] = ($routeId === '' || $routeId === null) ? null : $routeId;
        }

        $this->merge(['weekly_routes' => $normalized]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'weekly_routes' => ['nullable', 'array'],
            'weekly_routes.*' => ['nullable', 'integer', 'exists:routes,id'],
        ];
    }
}
