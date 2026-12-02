<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAlertRuleRequest;
use App\Http\Requests\UpdateAlertRuleRequest;
use App\Http\Resources\AlertRuleResource;
use App\Models\AlertRule;
use Illuminate\Http\Request;

class AlertRuleController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', AlertRule::class);

        $rules = AlertRule::query()
            ->when($request->filled('sensor_id'), fn ($q) => $q->where('sensor_id', $request->integer('sensor_id')))
            ->when($request->filled('state'), fn ($q) => $q->where('current_state', $request->string('state')))
            ->latest('id')
            ->paginate(min((int) $request->integer('per_page', 25) ?: 25, 100));

        return AlertRuleResource::collection($rules);
    }

    public function store(StoreAlertRuleRequest $request)
    {
        $rule = AlertRule::create($request->validated());

        return (new AlertRuleResource($rule))->response()->setStatusCode(201);
    }

    public function show(AlertRule $alertRule)
    {
        $this->authorize('view', $alertRule);

        return new AlertRuleResource($alertRule);
    }

    public function update(UpdateAlertRuleRequest $request, AlertRule $alertRule)
    {
        $alertRule->update($request->validated());

        return new AlertRuleResource($alertRule);
    }

    public function destroy(AlertRule $alertRule)
    {
        $this->authorize('delete', $alertRule);

        $alertRule->delete();

        return response()->json(null, 204);
    }
}
