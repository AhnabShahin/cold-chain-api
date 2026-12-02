<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SensorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sensor_id' => $this->sensor_id,
            'name' => $this->name,
            'location' => $this->location,
            'unit' => $this->unit,
            'offline_after_minutes' => $this->offline_after_minutes,
            'last_reading_at' => optional($this->last_reading_at)->toIso8601ZuluString(),
            'is_offline' => (bool) $this->is_offline,
            'created_at' => optional($this->created_at)->toIso8601ZuluString(),
        ];
    }
}
