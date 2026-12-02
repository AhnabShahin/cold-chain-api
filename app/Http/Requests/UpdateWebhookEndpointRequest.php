<?php

namespace App\Http\Requests;

use App\Models\WebhookEvent;
use App\Support\UrlSafety;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateWebhookEndpointRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('webhook_endpoint'));
    }

    public function rules(): array
    {
        return [
            'url' => ['sometimes', 'required', 'url', 'max:2048'],
            'events' => ['sometimes', 'required', 'array', 'min:1'],
            'events.*' => [Rule::in([
                WebhookEvent::TYPE_ALERT_TRIGGERED,
                WebhookEvent::TYPE_ALERT_RESOLVED,
                WebhookEvent::TYPE_SENSOR_OFFLINE,
            ])],
            'is_active' => ['boolean'],
            // Secret rotation is allowed but optional.
            'secret' => ['nullable', 'string', 'min:16', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->filled('url') && ! UrlSafety::isAllowed($this->input('url'))) {
                $validator->errors()->add(
                    'url',
                    'The webhook URL points to a private, local, or reserved address and is not allowed (SSRF protection).'
                );
            }
        });
    }
}
