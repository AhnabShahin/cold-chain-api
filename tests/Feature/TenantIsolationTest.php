<?php

namespace Tests\Feature;

use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase, CreatesTenants;

    public function test_a_tenant_cannot_see_another_tenants_sensor_and_gets_404(): void
    {
        $a = $this->makeTenant('Acme');
        $b = $this->makeTenant('Globex');

        // Reset context so the setup writes above don't leak into the request.
        app(TenantContext::class)->clear();

        $sensorB = $this->makeSensor($b['tenant'], 'freezer-01');
        app(TenantContext::class)->clear();

        // Tenant A tries to read Tenant B's sensor -> must be 404, never 403.
        $response = $this->getJson("/api/sensors/{$sensorB->id}", $this->dashboardHeaders($a['owner']));

        $response->assertNotFound();
    }

    public function test_sensor_listing_only_shows_own_tenant_sensors(): void
    {
        $a = $this->makeTenant('Acme');
        $b = $this->makeTenant('Globex');
        $this->makeSensor($a['tenant'], 'a-1');
        $this->makeSensor($a['tenant'], 'a-2');
        $this->makeSensor($b['tenant'], 'b-1');
        app(TenantContext::class)->clear();

        $response = $this->getJson('/api/sensors', $this->dashboardHeaders($a['owner']));

        $response->assertOk();
        $this->assertCount(2, $response->json('data'));
    }

    public function test_mismatched_tenant_header_is_404(): void
    {
        $a = $this->makeTenant('Acme');
        $b = $this->makeTenant('Globex');
        app(TenantContext::class)->clear();

        $headers = $this->dashboardHeaders($a['owner']);
        $headers['X-Tenant-ID'] = (string) $b['tenant']->id; // claim another tenant

        $this->getJson('/api/sensors', $headers)->assertNotFound();
    }

    public function test_reading_rejected_for_sensor_not_owned_by_key_tenant(): void
    {
        $a = $this->makeTenant('Acme');
        $b = $this->makeTenant('Globex');
        $this->makeSensor($b['tenant'], 'freezer-01');
        app(TenantContext::class)->clear();

        // Use tenant A's key but reference tenant B's sensor id -> 404.
        $this->postJson('/api/readings', [
            'sensor_id' => 'freezer-01',
            'value' => 5.0,
            'timestamp' => now()->toIso8601String(),
        ], ['X-Sensor-Key' => $a['sensor_key'], 'Accept' => 'application/json'])
            ->assertNotFound();
    }
}
