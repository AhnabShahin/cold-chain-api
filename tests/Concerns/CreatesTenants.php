<?php

namespace Tests\Concerns;

use App\Enums\Role;
use App\Models\AlertRule;
use App\Models\Sensor;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

trait CreatesTenants
{
    protected function makeTenant(string $name = 'Acme'): array
    {
        [$rawKey, $hash] = Tenant::generateSensorApiKey();
        $tenant = Tenant::create(['name' => $name, 'sensor_api_key_hash' => $hash]);

        $owner = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Owner',
            'email' => 'owner@'.strtolower($name).'.test',
            'role' => Role::Owner->value,
            'password' => Hash::make('password'),
        ]);

        $staff = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Staff',
            'email' => 'staff@'.strtolower($name).'.test',
            'role' => Role::Staff->value,
            'password' => Hash::make('password'),
        ]);

        return compact('tenant', 'owner', 'staff') + ['sensor_key' => $rawKey];
    }

    protected function makeSensor(Tenant $tenant, string $sensorId = 'fridge-01', int $offlineAfter = 30): Sensor
    {
        return Sensor::create([
            'tenant_id' => $tenant->id,
            'sensor_id' => $sensorId,
            'name' => 'Fridge',
            'location' => 'A',
            'offline_after_minutes' => $offlineAfter,
        ]);
    }

    protected function makeRule(Sensor $sensor, string $op = '>', float $threshold = 8, int $duration = 10): AlertRule
    {
        return AlertRule::create([
            'tenant_id' => $sensor->tenant_id,
            'sensor_id' => $sensor->id,
            'name' => 'Rule',
            'operator' => $op,
            'threshold' => $threshold,
            'duration_minutes' => $duration,
            'is_active' => true,
        ]);
    }

    /** Authenticated dashboard headers for a user. */
    protected function dashboardHeaders(User $user): array
    {
        $token = $user->createToken('test')->plainTextToken;

        return [
            'Authorization' => 'Bearer '.$token,
            'X-Tenant-ID' => (string) $user->tenant_id,
            'Accept' => 'application/json',
        ];
    }
}
