<?php

namespace App\Jobs;

use App\Models\Reading;
use App\Models\Sensor;
use App\Services\AlertEvaluator;
use App\Support\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Processes one ingested reading off the queue:
 *   1. re-establishes tenant context (isolation must survive into background work),
 *   2. stores the reading, ignoring duplicates (sensor + timestamp),
 *   3. updates the sensor's last-reading / offline state,
 *   4. runs the alert state machine.
 */
class ProcessReadingJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $tenantId,
        public int $sensorId,
        public float $value,
        public string $timestamp,
    ) {}

    public function handle(TenantContext $context, AlertEvaluator $evaluator): void
    {
        // Rehydrate the tenant so every query in this job is tenant-scoped.
        $context->set($this->tenantId);

        $sensor = Sensor::find($this->sensorId);

        if (! $sensor) {
            // Sensor removed between ingestion and processing — nothing to do.
            return;
        }

        $recordedAt = Carbon::parse($this->timestamp);

        // Idempotent store: the unique (sensor_id, recorded_at) index makes a
        // duplicate reading a no-op. wasRecentlyCreated tells us if it was new.
        $reading = Reading::firstOrCreate(
            [
                'sensor_id' => $sensor->id,
                'recorded_at' => $recordedAt,
            ],
            [
                'tenant_id' => $this->tenantId,
                'value' => $this->value,
            ],
        );

        if (! $reading->wasRecentlyCreated) {
            // Duplicate reading: ignore safely, do not re-evaluate.
            return;
        }

        $this->touchSensorState($sensor, $recordedAt);

        $evaluator->evaluate($sensor, $reading);
    }

    /**
     * Advance the sensor's last-reading timestamp (only for newer readings) and
     * clear the offline flag — a fresh reading means the outage is over.
     */
    protected function touchSensorState(Sensor $sensor, Carbon $recordedAt): void
    {
        $dirty = false;

        if ($sensor->last_reading_at === null || $recordedAt->greaterThan($sensor->last_reading_at)) {
            $sensor->last_reading_at = $recordedAt;
            $dirty = true;
        }

        if ($sensor->is_offline) {
            $sensor->is_offline = false;
            $dirty = true;
        }

        if ($dirty) {
            $sensor->save();
        }
    }

    public function failed(\Throwable $e): void
    {
        Log::error('ProcessReadingJob failed', [
            'tenant_id' => $this->tenantId,
            'sensor_id' => $this->sensorId,
            'error' => $e->getMessage(),
        ]);
    }
}
