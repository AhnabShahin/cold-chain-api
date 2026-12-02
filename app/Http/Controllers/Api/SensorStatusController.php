<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Sensor;
use Illuminate\Http\Request;

class SensorStatusController extends Controller
{
    /**
     * Sensor status report: latest reading + online/offline state per sensor.
     * Uses eager-loaded latestReading (one extra query total, not per row) to
     * avoid N+1.
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Sensor::class);

        $sensors = Sensor::query()
            ->with('latestReading')
            ->orderBy('sensor_id')
            ->paginate(min((int) $request->integer('per_page', 25) ?: 25, 100));

        $sensors->getCollection()->transform(function (Sensor $sensor) {
            $latest = $sensor->latestReading;

            return [
                'id' => $sensor->id,
                'sensor_id' => $sensor->sensor_id,
                'name' => $sensor->name,
                'location' => $sensor->location,
                'unit' => $sensor->unit,
                'is_offline' => (bool) $sensor->is_offline,
                'status' => $sensor->is_offline ? 'offline' : 'online',
                'offline_after_minutes' => $sensor->offline_after_minutes,
                'last_reading' => $latest ? [
                    'value' => (float) $latest->value,
                    'recorded_at' => $latest->recorded_at->toIso8601ZuluString(),
                ] : null,
            ];
        });

        return response()->json($sensors);
    }
}
