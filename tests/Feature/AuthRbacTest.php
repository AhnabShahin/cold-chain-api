<?php

namespace Tests\Feature;

use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class AuthRbacTest extends TestCase
{
    use RefreshDatabase, CreatesTenants;

    public function test_login_returns_a_token(): void
    {
        $t = $this->makeTenant();
        app(TenantContext::class)->clear();

        $this->postJson('/api/login', [
            'tenant_id' => $t['tenant']->id,
            'email' => $t['owner']->email,
            'password' => 'password',
        ])->assertOk()->assertJsonStructure(['token', 'user' => ['role']]);
    }

    public function test_owner_can_create_a_sensor(): void
    {
        $t = $this->makeTenant();
        app(TenantContext::class)->clear();

        $this->postJson('/api/sensors', [
            'sensor_id' => 'fridge-99',
            'name' => 'New Fridge',
        ], $this->dashboardHeaders($t['owner']))->assertCreated();
    }

    public function test_staff_cannot_create_a_sensor(): void
    {
        $t = $this->makeTenant();
        app(TenantContext::class)->clear();

        $this->postJson('/api/sensors', [
            'sensor_id' => 'fridge-99',
            'name' => 'New Fridge',
        ], $this->dashboardHeaders($t['staff']))->assertForbidden();
    }

    public function test_staff_can_view_sensors(): void
    {
        $t = $this->makeTenant();
        $this->makeSensor($t['tenant']);
        app(TenantContext::class)->clear();

        $this->getJson('/api/sensors', $this->dashboardHeaders($t['staff']))
            ->assertOk();
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->getJson('/api/sensors', ['Accept' => 'application/json'])
            ->assertUnauthorized();
    }
}
