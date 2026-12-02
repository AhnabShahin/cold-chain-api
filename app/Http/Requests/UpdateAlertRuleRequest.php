<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAlertRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('alert_rule'));
    }

    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:255'],
            'operator' => ['sometimes', 'required', Rule::in(['>', '<'])],
            'threshold' => ['sometimes', 'required', 'numeric'],
            'duration_minutes' => ['sometimes', 'required', 'integer', 'min:0', 'max:10080'],
            'is_active' => ['boolean'],
        ];
    }
}
