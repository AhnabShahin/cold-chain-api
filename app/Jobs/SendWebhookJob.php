<?php

namespace App\Jobs;

use App\Models\WebhookDelivery;
use App\Models\WebhookDeliveryAttempt;
use App\Services\WebhookService;
use App\Support\TenantContext;
use App\Support\UrlSafety;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Delivers one webhook event to one endpoint, from the queue.
 *
 * Reliability guarantees:
 *  - Signed with HMAC-SHA256 over the exact JSON body.
 *  - 5s timeout per attempt.
 *  - Retries with exponential backoff, up to max_attempts (>= 6, i.e. 5 retries).
 *  - The SAME event id is sent on every retry (the delivery/event is fixed), so
 *    receivers can de-duplicate.
 *  - Every attempt is logged. One slow/failing endpoint only occupies a single
 *    webhook worker and never blocks ingestion or other tenants' deliveries.
 */
class SendWebhookJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $deliveryId,
        public int $tenantId,
    ) {}

    public function tries(): int
    {
        return (int) config('coldchain.webhooks.max_attempts', 6);
    }

    /** Exponential backoff (seconds) between attempts. */
    public function backoff(): array
    {
        return config('coldchain.webhooks.backoff', [60, 300, 900, 1800, 3600]);
    }

    public function handle(TenantContext $context): void
    {
        $context->set($this->tenantId);

        $delivery = WebhookDelivery::with(['event', 'endpoint'])->find($this->deliveryId);

        if (! $delivery || $delivery->status === WebhookDelivery::STATUS_DELIVERED) {
            return;
        }

        $endpoint = $delivery->endpoint;
        $attemptNo = $this->attempts();

        // Endpoint removed or deactivated after queueing: stop, do not retry.
        if (! $endpoint || ! $endpoint->is_active) {
            $this->logAttempt($delivery, $attemptNo, 'failed', null, 'Endpoint inactive or removed', null);
            $this->markFailed($delivery, $attemptNo, null);

            return;
        }

        // SSRF re-check at send time (config may have changed, DNS may re-point).
        if (! UrlSafety::isAllowed($endpoint->url)) {
            $this->logAttempt($delivery, $attemptNo, 'failed', null, 'Blocked by SSRF protection', null);
            $this->markFailed($delivery, $attemptNo, null);

            return;
        }

        $payload = WebhookService::buildPayload($delivery->event);
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $timestamp = (string) now()->getTimestamp();
        $signature = hash_hmac('sha256', $body, $endpoint->secret);

        $code = null;
        $error = null;
        $success = false;
        $start = microtime(true);

        try {
            $response = Http::timeout((int) config('coldchain.webhooks.timeout', 5))
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-Event-Id' => $delivery->webhook_event_id,
                    'X-Timestamp' => $timestamp,
                    'X-Signature' => 'sha256='.$signature,
                ])
                ->withBody($body, 'application/json')
                ->post($endpoint->url);

            $code = $response->status();
            $success = $response->successful(); // 2xx
            if (! $success) {
                $error = "Non-2xx response: {$code}";
            }
        } catch (ConnectionException $e) {
            $error = 'Connection/timeout: '.$e->getMessage();
        } catch (\Throwable $e) {
            $error = 'Delivery error: '.$e->getMessage();
        }

        $durationMs = (int) round((microtime(true) - $start) * 1000);
        $this->logAttempt($delivery, $attemptNo, $success ? 'success' : 'failed', $code, $error, $durationMs);

        $delivery->attempts = $attemptNo;
        $delivery->last_response_code = $code;

        if ($success) {
            $delivery->status = WebhookDelivery::STATUS_DELIVERED;
            $delivery->delivered_at = now();
            $delivery->next_retry_at = null;
            $delivery->save();

            return;
        }

        // Failure: record when the next retry is due, then throw so the queue
        // reschedules this exact job (same event id) with backoff.
        if ($attemptNo < $delivery->max_attempts) {
            $backoff = $this->backoff();
            $delay = $backoff[$attemptNo - 1] ?? end($backoff);
            $delivery->next_retry_at = now()->addSeconds($delay);
        }
        $delivery->save();

        throw new \RuntimeException("Webhook delivery {$delivery->id} failed: ".($error ?? 'unknown'));
    }

    /** Called by the queue when all attempts are exhausted. */
    public function failed(\Throwable $e): void
    {
        $context = app(TenantContext::class);
        $context->set($this->tenantId);

        $delivery = WebhookDelivery::find($this->deliveryId);

        if ($delivery && $delivery->status !== WebhookDelivery::STATUS_DELIVERED) {
            $delivery->status = WebhookDelivery::STATUS_FAILED;
            $delivery->next_retry_at = null;
            $delivery->save();
        }
    }

    protected function markFailed(WebhookDelivery $delivery, int $attemptNo, ?int $code): void
    {
        $delivery->attempts = $attemptNo;
        $delivery->last_response_code = $code;
        $delivery->status = WebhookDelivery::STATUS_FAILED;
        $delivery->next_retry_at = null;
        $delivery->save();
    }

    protected function logAttempt(
        WebhookDelivery $delivery,
        int $attemptNo,
        string $status,
        ?int $code,
        ?string $error,
        ?int $durationMs,
    ): void {
        WebhookDeliveryAttempt::create([
            'webhook_delivery_id' => $delivery->id,
            'attempt_number' => $attemptNo,
            'status' => $status,
            'response_code' => $code,
            'error' => $error,
            'duration_ms' => $durationMs,
            'created_at' => now(),
        ]);
    }
}
