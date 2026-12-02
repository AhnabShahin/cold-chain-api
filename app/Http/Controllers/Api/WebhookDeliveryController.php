<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\WebhookDeliveryResource;
use App\Jobs\SendWebhookJob;
use App\Models\WebhookDelivery;
use App\Support\TenantContext;
use Illuminate\Http\Request;

class WebhookDeliveryController extends Controller
{
    /**
     * Webhook delivery log with filters for endpoint and status.
     * Eager-loads event + attempt logs to avoid N+1.
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', WebhookDelivery::class);

        $validated = $request->validate([
            'webhook_endpoint_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:pending,delivered,failed'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $deliveries = WebhookDelivery::query()
            ->with(['event', 'attemptLogs'])
            ->when(isset($validated['webhook_endpoint_id']), fn ($q) => $q->where('webhook_endpoint_id', $validated['webhook_endpoint_id']))
            ->when(isset($validated['status']), fn ($q) => $q->where('status', $validated['status']))
            ->latest('id')
            ->paginate($validated['per_page'] ?? 25);

        return WebhookDeliveryResource::collection($deliveries);
    }

    public function show(WebhookDelivery $webhookDelivery)
    {
        $this->authorize('view', $webhookDelivery);

        $webhookDelivery->load(['event', 'attemptLogs', 'endpoint']);

        return new WebhookDeliveryResource($webhookDelivery);
    }

    /**
     * Manually re-send a delivery (Owner only). Re-queues the SAME delivery, so
     * the same event id is used — receivers can still de-duplicate.
     */
    public function resend(WebhookDelivery $webhookDelivery, TenantContext $context)
    {
        $this->authorize('resend', $webhookDelivery);

        // Reset delivery to pending so the retry pipeline runs cleanly again.
        $webhookDelivery->update([
            'status' => WebhookDelivery::STATUS_PENDING,
            'next_retry_at' => null,
        ]);

        SendWebhookJob::dispatch($webhookDelivery->id, $context->id())
            ->onQueue(config('coldchain.webhooks.queue', 'webhooks'));

        return response()->json([
            'message' => 'Delivery re-queued.',
            'delivery_id' => $webhookDelivery->id,
        ], 202);
    }
}
