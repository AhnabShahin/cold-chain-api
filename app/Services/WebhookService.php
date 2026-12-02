<?php

namespace App\Services;

use App\Jobs\SendWebhookJob;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Models\WebhookEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class WebhookService
{
    /**
     * Create a webhook event and fan it out to one delivery per active,
     * subscribed endpoint. Each delivery is processed on the dedicated webhook
     * queue so a slow endpoint never blocks ingestion or other tenants.
     *
     * Runs in the tenant's context (global scope auto-fills tenant_id).
     */
    public function emit(int $tenantId, string $type, array $data): WebhookEvent
    {
        $event = new WebhookEvent([
            'id' => 'evt_'.Str::lower((string) Str::ulid()),
            'tenant_id' => $tenantId,
            'type' => $type,
            'payload' => $data,
            'created_at' => now(),
        ]);
        $event->save();

        $endpoints = WebhookEndpoint::query()
            ->where('is_active', true)
            ->get()
            ->filter(fn (WebhookEndpoint $e) => $e->subscribesTo($type));

        foreach ($endpoints as $endpoint) {
            $delivery = WebhookDelivery::create([
                'tenant_id' => $tenantId,
                'webhook_event_id' => $event->id,
                'webhook_endpoint_id' => $endpoint->id,
                'status' => WebhookDelivery::STATUS_PENDING,
                'max_attempts' => config('coldchain.webhooks.max_attempts', 6),
            ]);

            SendWebhookJob::dispatch($delivery->id, $tenantId)
                ->onQueue(config('coldchain.webhooks.queue', 'webhooks'));
        }

        return $event;
    }

    /**
     * Build the exact JSON body that is signed and sent. Deterministic so that
     * every retry produces an identical body and signature.
     */
    public static function buildPayload(WebhookEvent $event): array
    {
        return [
            'id' => $event->id,
            'type' => $event->type,
            'created_at' => Carbon::parse($event->created_at)->toIso8601ZuluString(),
            'tenant_id' => $event->tenant_id,
            'data' => $event->payload,
        ];
    }
}
