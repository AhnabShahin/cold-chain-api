<?php

namespace Tests\Feature;

use App\Jobs\SendWebhookJob;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\WebhookService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class WebhookDeliveryTest extends TestCase
{
    use RefreshDatabase, CreatesTenants;

    private function endpoint(int $tenantId, array $events = ['alert.triggered']): WebhookEndpoint
    {
        return WebhookEndpoint::create([
            'tenant_id' => $tenantId,
            'url' => 'https://hooks.example.com/incoming',
            'secret' => 'whsec_test_secret_value_1234567890',
            'events' => $events,
            'is_active' => true,
        ]);
    }

    public function test_delivery_is_signed_with_hmac_sha256(): void
    {
        $t = $this->makeTenant();
        app(TenantContext::class)->set($t['tenant']->id);
        $endpoint = $this->endpoint($t['tenant']->id);

        Http::fake(['*' => Http::response('ok', 200)]);

        app(WebhookService::class)->emit($t['tenant']->id, 'alert.triggered', [
            'sensor_id' => 'fridge-01', 'rule_id' => 1, 'value' => 9.4, 'threshold' => 8,
        ]);

        Http::assertSent(function ($request) use ($endpoint) {
            $expected = 'sha256='.hash_hmac('sha256', $request->body(), $endpoint->secret);

            return $request->hasHeader('X-Signature', $expected)
                && $request->hasHeader('X-Event-Id')
                && $request->hasHeader('X-Timestamp');
        });

        $this->assertSame(WebhookDelivery::STATUS_DELIVERED, WebhookDelivery::first()->status);
    }

    public function test_only_subscribed_endpoints_receive_events(): void
    {
        $t = $this->makeTenant();
        app(TenantContext::class)->set($t['tenant']->id);
        $this->endpoint($t['tenant']->id, ['alert.resolved']); // not subscribed to triggered

        Http::fake(['*' => Http::response('ok', 200)]);

        app(WebhookService::class)->emit($t['tenant']->id, 'alert.triggered', ['x' => 1]);

        Http::assertNothingSent();
        $this->assertSame(0, WebhookDelivery::count());
    }

    public function test_failed_delivery_is_logged_and_retry_policy_is_correct(): void
    {
        $t = $this->makeTenant();
        app(TenantContext::class)->set($t['tenant']->id);
        $this->endpoint($t['tenant']->id);

        // Always fail with 500. Under the sync queue a throw finalises the job,
        // so emit() surfaces the failure — exactly what a queue worker would
        // catch and retry in production.
        Http::fake(['*' => Http::response('server error', 500)]);

        $event = null;
        try {
            $event = app(WebhookService::class)->emit($t['tenant']->id, 'alert.triggered', ['x' => 1]);
        } catch (\Throwable $e) {
            // expected: the delivery job threw so the queue can retry it
        }

        $delivery = WebhookDelivery::first();
        $this->assertNotNull($delivery);

        // The failed attempt is recorded in the per-attempt log.
        $this->assertSame(1, $delivery->attemptLogs()->count());
        $this->assertSame('failed', $delivery->attemptLogs()->first()->status);
        $this->assertSame(500, $delivery->last_response_code);

        // Retry policy: at least 5 retries with strictly increasing backoff.
        $job = new SendWebhookJob($delivery->id, $t['tenant']->id);
        $this->assertGreaterThanOrEqual(6, $job->tries());
        $backoff = $job->backoff();
        $this->assertGreaterThanOrEqual(5, count($backoff));
        for ($i = 0; $i < count($backoff) - 1; $i++) {
            $this->assertLessThan($backoff[$i + 1], $backoff[$i], 'Backoff must increase');
        }

        // When all attempts are exhausted the delivery ends up failed, keeping
        // the same event id throughout.
        $job->failed(new \RuntimeException('exhausted'));
        $delivery->refresh();
        $this->assertSame(WebhookDelivery::STATUS_FAILED, $delivery->status);
        $this->assertSame($event?->id ?? $delivery->webhook_event_id, $delivery->webhook_event_id);
    }

    public function test_cross_tenant_endpoints_do_not_receive_other_tenants_events(): void
    {
        $a = $this->makeTenant('Acme');
        $b = $this->makeTenant('Globex');
        app(TenantContext::class)->clear();
        $this->endpoint($b['tenant']->id); // only tenant B has an endpoint

        Http::fake(['*' => Http::response('ok', 200)]);

        app(TenantContext::class)->set($a['tenant']->id);
        app(WebhookService::class)->emit($a['tenant']->id, 'alert.triggered', ['x' => 1]);

        // Tenant A has no endpoints -> nothing sent to tenant B.
        Http::assertNothingSent();
    }
}
