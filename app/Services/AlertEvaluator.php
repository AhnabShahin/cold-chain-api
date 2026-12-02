<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Reading;
use App\Models\Sensor;
use App\Models\WebhookEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The alert state machine.
 *
 * For a single reading it evaluates every active rule on the sensor and moves
 * each rule between OK and ALERTING, writing alert history and queueing webhook
 * events only on an actual state change.
 *
 * Key properties:
 *  - Duration: a rule only fires once its condition has held for the full
 *    duration window (0 = immediate). The window is tracked with
 *    `breach_started_at`, so we never load all readings into memory.
 *  - Duplicates: handled upstream by the unique (sensor, recorded_at) index.
 *    An already-ALERTING rule produces no further webhooks.
 *  - Out-of-order: all comparisons use the reading's own timestamp. A stale
 *    reading (older than what we've already applied) can refine the breach
 *    window but cannot drive a forward transition.
 *  - Concurrency: each rule row is locked FOR UPDATE inside a transaction so
 *    two workers processing the same sensor cannot double-fire.
 */
class AlertEvaluator
{
    public function __construct(private WebhookService $webhooks) {}

    public function evaluate(Sensor $sensor, Reading $reading): void
    {
        $value = (float) $reading->value;
        $t = Carbon::parse($reading->recorded_at);

        /** @var array<int, array{type:string, data:array}> $emissions */
        $emissions = [];

        DB::transaction(function () use ($sensor, $value, $t, &$emissions) {
            $rules = AlertRule::query()
                ->where('sensor_id', $sensor->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->get();

            foreach ($rules as $rule) {
                $emission = $this->applyRule($rule, $sensor, $value, $t);
                if ($emission) {
                    $emissions[] = $emission;
                }
            }
        });

        // Emit only after the state transaction has committed, so webhook jobs
        // are never queued for a rolled-back state change.
        foreach ($emissions as $emission) {
            $this->webhooks->emit($sensor->tenant_id, $emission['type'], $emission['data']);
        }
    }

    /**
     * @return array{type:string, data:array}|null The event to emit, if any.
     */
    protected function applyRule(AlertRule $rule, Sensor $sensor, float $value, Carbon $t): ?array
    {
        $breaks = $rule->isBreached($value);
        $durationSeconds = $rule->duration_minutes * 60;
        $isNewest = $rule->last_evaluated_at === null
            || $t->greaterThanOrEqualTo($rule->last_evaluated_at);

        $emission = null;

        if ($breaks) {
            if ($rule->current_state === AlertRule::STATE_OK) {
                // Open or extend the breach window using the earliest breaching
                // timestamp seen in this streak.
                if ($rule->breach_started_at === null || $t->lessThan($rule->breach_started_at)) {
                    $rule->breach_started_at = $t;
                }

                $elapsed = $t->diffInSeconds($rule->breach_started_at, absolute: true);

                if ($elapsed >= $durationSeconds && $isNewest) {
                    $rule->current_state = AlertRule::STATE_ALERTING;

                    Alert::create([
                        'tenant_id' => $rule->tenant_id,
                        'alert_rule_id' => $rule->id,
                        'sensor_id' => $sensor->id,
                        'state' => Alert::STATE_ALERTING,
                        'started_at' => $rule->breach_started_at,
                        'triggered_value' => $value,
                    ]);

                    $emission = [
                        'type' => WebhookEvent::TYPE_ALERT_TRIGGERED,
                        'data' => $this->alertData($sensor, $rule, $value),
                    ];
                }
            }
            // Already ALERTING: no duplicate webhook, nothing to do.
        } else {
            // Reading no longer breaks the rule: window resets.
            $rule->breach_started_at = null;

            if ($rule->current_state === AlertRule::STATE_ALERTING && $isNewest) {
                $rule->current_state = AlertRule::STATE_OK;

                $open = Alert::query()
                    ->where('alert_rule_id', $rule->id)
                    ->whereNull('ended_at')
                    ->latest('started_at')
                    ->first();

                if ($open) {
                    $open->update([
                        'state' => Alert::STATE_RESOLVED,
                        'ended_at' => $t,
                    ]);
                }

                $emission = [
                    'type' => WebhookEvent::TYPE_ALERT_RESOLVED,
                    'data' => $this->alertData($sensor, $rule, $value),
                ];
            }
        }

        if ($rule->last_evaluated_at === null || $t->greaterThan($rule->last_evaluated_at)) {
            $rule->last_evaluated_at = $t;
        }

        $rule->save();

        return $emission;
    }

    protected function alertData(Sensor $sensor, AlertRule $rule, float $value): array
    {
        return [
            'sensor_id' => $sensor->sensor_id,
            'rule_id' => $rule->id,
            'value' => $value,
            'threshold' => (float) $rule->threshold,
        ];
    }
}
