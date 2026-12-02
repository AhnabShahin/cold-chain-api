<?php

namespace App\Http\Requests;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSensorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', \App\Models\Sensor::class);
    }

    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->id();

        return [
            'sensor_id' => [
                'required', 'string', 'max:255',
                Rule::unique('sensors', 'sensor_id')->where('tenant_id', $tenantId),
            ],
            'name' => ['required', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'unit' => ['nullable', 'string', 'max:16'],
            'offline_after_minutes' => ['nullable', 'integer', 'min:1', 'max:10080'],
        ];
    }
}
