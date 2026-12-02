<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSensorRequest;
use App\Http\Requests\UpdateSensorRequest;
use App\Http\Resources\SensorResource;
use App\Models\Sensor;
use Illuminate\Http\Request;

class SensorController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', Sensor::class);

        $sensors = Sensor::query()
            ->when($request->filled('is_offline'), fn ($q) => $q->where('is_offline', $request->boolean('is_offline')))
            ->orderBy('sensor_id')
            ->paginate($this->perPage($request));

        return SensorResource::collection($sensors);
    }

    public function store(StoreSensorRequest $request)
    {
        $sensor = Sensor::create($request->validated());

        return (new SensorResource($sensor))->response()->setStatusCode(201);
    }

    public function show(Sensor $sensor)
    {
        $this->authorize('view', $sensor);

        return new SensorResource($sensor);
    }

    public function update(UpdateSensorRequest $request, Sensor $sensor)
    {
        $sensor->update($request->validated());

        return new SensorResource($sensor);
    }

    public function destroy(Sensor $sensor)
    {
        $this->authorize('delete', $sensor);

        $sensor->delete();

        return response()->json(null, 204);
    }

    private function perPage(Request $request): int
    {
        return min((int) $request->integer('per_page', 25) ?: 25, 100);
    }
}
