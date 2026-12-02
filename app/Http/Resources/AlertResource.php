<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AlertResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'alert_rule_id' => $this->alert_rule_id,
            'sensor_id' => $this->sensor_id,
            'state' => $this->state,
            'started_at' => optional($this->started_at)->toIso8601ZuluString(),
            'ended_at' => optional($this->ended_at)->toIso8601ZuluString(),
            'triggered_value' => (float) $this->triggered_value,
            'sensor' => new SensorResource($this->whenLoaded('sensor')),
            'rule' => new AlertRuleResource($this->whenLoaded('alertRule')),
        ];
    }
}
