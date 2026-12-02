<?php

namespace App\Http\Requests;

use App\Models\Sensor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAlertRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', \App\Models\AlertRule::class);
    }

    public function rules(): array
    {
        return [
            // Must reference a sensor that exists within the current tenant. The
            // tenant scope makes the exists-check tenant-safe automatically.
            'sensor_id' => [
                'required', 'integer',
                Rule::exists('sensors', 'id'),
            ],
            'name' => ['nullable', 'string', 'max:255'],
            'operator' => ['required', Rule::in(['>', '<'])],
            'threshold' => ['required', 'numeric'],
            'duration_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'is_active' => ['boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        // Guard: ensure the sensor really belongs to this tenant before the
        // exists rule, keeping cross-tenant ids out entirely.
        if ($this->filled('sensor_id') && ! Sensor::whereKey($this->input('sensor_id'))->exists()) {
            abort(404, 'Unknown sensor for this tenant.');
        }
    }
}
