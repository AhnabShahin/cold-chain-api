<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AlertResource;
use App\Models\Alert;
use Illuminate\Http\Request;

class AlertController extends Controller
{
    /**
     * Alert history with filters for date range, sensor and state.
     * Eager-loads sensor + rule to avoid N+1 queries.
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Alert::class);

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'sensor_id' => ['nullable', 'integer'],
            'state' => ['nullable', 'in:ALERTING,RESOLVED'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $alerts = Alert::query()
            ->with(['sensor', 'alertRule'])
            ->when(isset($validated['from']), fn ($q) => $q->where('started_at', '>=', $validated['from']))
            ->when(isset($validated['to']), fn ($q) => $q->where('started_at', '<=', $validated['to']))
            ->when(isset($validated['sensor_id']), fn ($q) => $q->where('sensor_id', $validated['sensor_id']))
            ->when(isset($validated['state']), fn ($q) => $q->where('state', $validated['state']))
            ->latest('started_at')
            ->paginate($validated['per_page'] ?? 25);

        return AlertResource::collection($alerts);
    }
}
