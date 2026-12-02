<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Reading;
use App\Services\AlertEvaluator;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class AlertStateMachineTest extends TestCase
{
    use RefreshDatabase, CreatesTenants;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(); // swallow webhook deliveries
    }

    private function feed(AlertRule $rule, array $points): void
    {
        $evaluator = app(AlertEvaluator::class);
        $sensor = $rule->sensor;

        foreach ($points as [$value, $minutesAgo]) {
            $reading = Reading::create([
                'tenant_id' => $sensor->tenant_id,
                'sensor_id' => $sensor->id,
                'value' => $value,
                'recorded_at' => now()->subMinutes($minutesAgo),
            ]);
            $evaluator->evaluate($sensor, $reading->fresh());
        }
    }

    public function test_rule_does_not_alert_before_duration_elapses(): void
    {
        $t = $this->makeTenant();
        app(TenantContext::class)->set($t['tenant']->id);
        $sensor = $this->makeSensor($t['tenant']);
        $rule = $this->makeRule($sensor, '>', 8, 10); // > 8 for 10 minutes

        // Breach window is only ~6 minutes wide — below the 10-minute duration.
        $this->feed($rule, [[9.2, 6], [9.4, 3], [9.5, 0]]);

        $this->assertSame(AlertRule::STATE_OK, $rule->fresh()->current_state);
        $this->assertSame(0, Alert::count());
    }

    public function test_immediate_alert_when_duration_zero(): void
    {
        $t = $this->makeTenant();
        app(TenantContext::class)->set($t['tenant']->id);
        $sensor = $this->makeSensor($t['tenant']);
        $rule = $this->makeRule($sensor, '>', 8, 0); // immediate

        $this->feed($rule, [[9.0, 0]]);

        $this->assertSame(AlertRule::STATE_ALERTING, $rule->fresh()->current_state);
        $this->assertSame(1, Alert::where('state', Alert::STATE_ALERTING)->count());
    }

    public function test_alert_triggers_after_full_duration_and_resolves(): void
    {
        $t = $this->makeTenant();
        app(TenantContext::class)->set($t['tenant']->id);
        $sensor = $this->makeSensor($t['tenant']);
        $rule = $this->makeRule($sensor, '>', 8, 10);

        // Sustained breach spanning 12 -> 2 minutes ago = 10 minutes -> ALERT.
        $this->feed($rule, [[9.1, 12], [9.3, 8], [9.6, 2]]);
        $this->assertSame(AlertRule::STATE_ALERTING, $rule->fresh()->current_state);
        $alert = Alert::first();
        $this->assertNotNull($alert);
        $this->assertNull($alert->ended_at);

        // Recovery resolves it.
        $this->feed($rule, [[4.0, 0]]);
        $this->assertSame(AlertRule::STATE_OK, $rule->fresh()->current_state);
        $this->assertNotNull($alert->fresh()->ended_at);
        $this->assertSame(Alert::STATE_RESOLVED, $alert->fresh()->state);
    }

    public function test_no_duplicate_alert_while_already_alerting(): void
    {
        $t = $this->makeTenant();
        app(TenantContext::class)->set($t['tenant']->id);
        $sensor = $this->makeSensor($t['tenant']);
        $rule = $this->makeRule($sensor, '>', 8, 0);

        $this->feed($rule, [[9.0, 5], [9.1, 4], [9.2, 3]]);

        // Only one ALERTING episode despite three breaching readings.
        $this->assertSame(1, Alert::count());
    }

    public function test_out_of_order_old_reading_does_not_flip_state(): void
    {
        $t = $this->makeTenant();
        app(TenantContext::class)->set($t['tenant']->id);
        $sensor = $this->makeSensor($t['tenant']);
        $rule = $this->makeRule($sensor, '>', 8, 0);

        // Current (newest) reading is normal -> OK.
        $this->feed($rule, [[4.0, 1]]);
        $this->assertSame(AlertRule::STATE_OK, $rule->fresh()->current_state);

        // A late-arriving OLD breaching reading (timestamp older than newest)
        // must not drive the state forward into ALERTING.
        $this->feed($rule, [[9.9, 10]]);
        $this->assertSame(AlertRule::STATE_OK, $rule->fresh()->current_state);
    }
}
