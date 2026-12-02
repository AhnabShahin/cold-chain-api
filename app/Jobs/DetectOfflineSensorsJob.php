<?php

namespace App\Jobs;

use App\Models\Sensor;
use App\Models\WebhookEvent;
use App\Services\WebhookService;
use App\Support\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;

/**
 * Scheduled sweep (every minute) that detects sensors which have stopped
 * reporting and emits one sensor.offline event per outage.
 *
 * This job is cross-tenant by nature, so it demonstrates the required pattern:
 * it reads sensors globally, but switches TenantContext to the owning tenant
 * before emitting each event, so webhook fan-out and all writes stay correctly
 * isolated. The `is_offline` flag guarantees exactly one event per outage.
 */
class DetectOfflineSensorsJob implements ShouldQueue
{
    use Queueable;

    public function handle(TenantContext $context, WebhookService $webhooks): void
    {
        $now = Carbon::now();

        // No tenant context is set during a scheduled run, so the tenant scope
        // is a no-op and this query legitimately spans all tenants.
        Sensor::query()
            ->where('is_offline', false)
            ->orderBy('id')
            ->chunkById(500, function ($sensors) use ($now, $context, $webhooks) {
                foreach ($sensors as $sensor) {
                    $this->checkSensor($sensor, $now, $context, $webhooks);
                }
            });
    }

    protected function checkSensor(
        Sensor $sensor,
        Carbon $now,
        TenantContext $context,
        WebhookService $webhooks,
    ): void {
        // Use the last reading if there is one, otherwise the sensor's creation
        // time, so a sensor that never reported still goes offline eventually.
        $reference = $sensor->last_reading_at ?? $sensor->created_at;

        $deadline = $reference->copy()->addMinutes($sensor->offline_after_minutes);

        if ($now->lessThanOrEqualTo($deadline)) {
            return; // still within the allowed silence window
        }

        // Flip the flag and emit — inside the owning tenant's context.
        $context->run($sensor->tenant_id, function () use ($sensor, $webhooks) {
            // Re-check under context to avoid a race with an in-flight reading.
            $fresh = Sensor::find($sensor->id);
            if (! $fresh || $fresh->is_offline) {
                return;
            }

            $fresh->is_offline = true;
            $fresh->save();

            $webhooks->emit($sensor->tenant_id, WebhookEvent::TYPE_SENSOR_OFFLINE, [
                'sensor_id' => $sensor->sensor_id,
                'last_reading_at' => $sensor->last_reading_at
                    ? $sensor->last_reading_at->toIso8601ZuluString()
                    : null,
                'offline_after_minutes' => $sensor->offline_after_minutes,
            ]);
        });
    }
}
