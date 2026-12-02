<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WebhookDeliveryAttemptResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'attempt_number' => $this->attempt_number,
            'status' => $this->status,
            'response_code' => $this->response_code,
            'error' => $this->error,
            'duration_ms' => $this->duration_ms,
            'created_at' => optional($this->created_at)->toIso8601ZuluString(),
        ];
    }
}
