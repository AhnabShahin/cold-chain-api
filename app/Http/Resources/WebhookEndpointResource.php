<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WebhookEndpointResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'url' => $this->url,
            'events' => $this->events,
            'is_active' => (bool) $this->is_active,
            'created_at' => optional($this->created_at)->toIso8601ZuluString(),
            // The secret is deliberately never exposed after creation. It is
            // only returned once, by the create endpoint, via `secret_once`.
            'secret_once' => $this->when(isset($this->secret_once), fn () => $this->secret_once),
        ];
    }
}
