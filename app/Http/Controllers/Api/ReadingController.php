<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReadingRequest;
use App\Jobs\ProcessReadingJob;
use App\Models\Sensor;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;

class ReadingController extends Controller
{
    /**
     * Ingest a sensor reading. The request is authenticated by sensor API key
     * (sensor.auth middleware). We only validate and enqueue here — all heavy
     * processing (storage, dedup, alert evaluation) happens on the queue — then
     * return 202 Accepted immediately.
     */
    public function store(StoreReadingRequest $request, TenantContext $context): JsonResponse
    {
        $data = $request->validated();

        // The sensor_id must belong to the tenant that owns the API key. The
        // global tenant scope guarantees this; an unknown/foreign sensor is a
        // 404, never a cross-tenant leak.
        $sensor = Sensor::where('sensor_id', $data['sensor_id'])->first();

        if (! $sensor) {
            abort(404, 'Unknown sensor for this tenant.');
        }

        ProcessReadingJob::dispatch(
            tenantId: $context->id(),
            sensorId: $sensor->id,
            value: (float) $data['value'],
            timestamp: $data['timestamp'],
        );

        return response()->json([
            'message' => 'Reading accepted for processing.',
        ], 202);
    }
}
