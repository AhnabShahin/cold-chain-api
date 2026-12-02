<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreWebhookEndpointRequest;
use App\Http\Requests\UpdateWebhookEndpointRequest;
use App\Http\Resources\WebhookEndpointResource;
use App\Models\WebhookEndpoint;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class WebhookEndpointController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', WebhookEndpoint::class);

        $endpoints = WebhookEndpoint::query()
            ->latest('id')
            ->paginate(min((int) $request->integer('per_page', 25) ?: 25, 100));

        return WebhookEndpointResource::collection($endpoints);
    }

    public function store(StoreWebhookEndpointRequest $request)
    {
        $data = $request->validated();

        // Use the provided secret or generate a strong one. It is shown exactly
        // once in this response and never again.
        $rawSecret = $data['secret'] ?? 'whsec_'.Str::random(40);

        $endpoint = WebhookEndpoint::create([
            'url' => $data['url'],
            'events' => $data['events'],
            'secret' => $rawSecret,
            'is_active' => $data['is_active'] ?? true,
        ]);

        $resource = new WebhookEndpointResource($endpoint);
        $endpoint->secret_once = $rawSecret; // surfaced only here

        return $resource->response()->setStatusCode(201);
    }

    public function show(WebhookEndpoint $webhookEndpoint)
    {
        $this->authorize('view', $webhookEndpoint);

        return new WebhookEndpointResource($webhookEndpoint);
    }

    public function update(UpdateWebhookEndpointRequest $request, WebhookEndpoint $webhookEndpoint)
    {
        $data = $request->validated();

        // Only overwrite the secret when a new one is explicitly supplied.
        if (empty($data['secret'])) {
            unset($data['secret']);
        }

        $webhookEndpoint->update($data);

        return new WebhookEndpointResource($webhookEndpoint);
    }

    public function destroy(WebhookEndpoint $webhookEndpoint)
    {
        $this->authorize('delete', $webhookEndpoint);

        $webhookEndpoint->delete();

        return response()->json(null, 204);
    }
}
