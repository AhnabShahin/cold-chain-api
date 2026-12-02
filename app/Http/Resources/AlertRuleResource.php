<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AlertRuleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sensor_id' => $this->sensor_id,
            'name' => $this->name,
            'operator' => $this->operator,
            'threshold' => (float) $this->threshold,
            'duration_minutes' => $this->duration_minutes,
            'is_active' => (bool) $this->is_active,
            'current_state' => $this->current_state,
            'created_at' => optional($this->created_at)->toIso8601ZuluString(),
        ];
    }
}
