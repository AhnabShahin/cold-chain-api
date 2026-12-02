<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('user'));
    }

    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->id();
        $userId = $this->route('user')->id;

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes', 'required', 'email', 'max:255',
                Rule::unique('users', 'email')->where('tenant_id', $tenantId)->ignore($userId),
            ],
            'password' => ['nullable', 'string', Password::min(8)],
            'role' => ['sometimes', 'required', Rule::in([Role::Owner->value, Role::Staff->value])],
        ];
    }
}
