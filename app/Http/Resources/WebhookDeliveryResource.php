<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WebhookDeliveryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event_id' => $this->webhook_event_id,
            'webhook_endpoint_id' => $this->webhook_endpoint_id,
            'status' => $this->status,
            'attempts' => $this->attempts,
            'max_attempts' => $this->max_attempts,
            'last_response_code' => $this->last_response_code,
            'next_retry_at' => optional($this->next_retry_at)->toIso8601ZuluString(),
            'delivered_at' => optional($this->delivered_at)->toIso8601ZuluString(),
            'created_at' => optional($this->created_at)->toIso8601ZuluString(),
            'event' => [
                'type' => $this->whenLoaded('event', fn () => $this->event->type),
            ],
            'attempt_logs' => WebhookDeliveryAttemptResource::collection($this->whenLoaded('attemptLogs')),
        ];
    }
}
