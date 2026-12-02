<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSensorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('sensor'));
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'unit' => ['sometimes', 'required', 'string', 'max:16'],
            'offline_after_minutes' => ['sometimes', 'required', 'integer', 'min:1', 'max:10080'],
        ];
    }
}
