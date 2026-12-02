<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\AlertRule;
use App\Models\Sensor;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $context = app(TenantContext::class);
        $summary = [];

        $summary[] = $this->seedTenant($context, 'Acme Pharmacy', 'acme', [
            ['sensor_id' => 'fridge-01', 'name' => 'Vaccine Fridge 1', 'location' => 'Pharmacy A', 'offline_after_minutes' => 15],
            ['sensor_id' => 'fridge-02', 'name' => 'Vaccine Fridge 2', 'location' => 'Pharmacy A', 'offline_after_minutes' => 15],
        ], ['sensor_id' => 'fridge-01', 'operator' => '>', 'threshold' => 8, 'duration_minutes' => 10]);

        $summary[] = $this->seedTenant($context, 'Globex Cold Storage', 'globex', [
            ['sensor_id' => 'freezer-01', 'name' => 'Walk-in Freezer', 'location' => 'Warehouse 3', 'offline_after_minutes' => 30],
        ], ['sensor_id' => 'freezer-01', 'operator' => '>', 'threshold' => -18, 'duration_minutes' => 0]);

        $context->clear();

        $this->command->newLine();
        $this->command->info('=== Seeded tenants (save these credentials) ===');
        foreach ($summary as $row) {
            $this->command->newLine();
            $this->command->line("Tenant #{$row['tenant_id']}  {$row['name']}");
            $this->command->line("  Owner login : owner@{$row['slug']}.test / password");
            $this->command->line("  Staff login : staff@{$row['slug']}.test / password");
            $this->command->line("  Sensor API key (X-Sensor-Key): {$row['sensor_key']}");
        }
        $this->command->newLine();
        $this->command->comment('Use tenant_id + email + password on POST /api/login, and the sensor key on POST /api/readings.');
    }

    private function seedTenant(TenantContext $context, string $name, string $slug, array $sensors, array $rule): array
    {
        [$rawKey, $hash] = Tenant::generateSensorApiKey();

        $tenant = Tenant::create(['name' => $name, 'sensor_api_key_hash' => $hash]);

        $context->set($tenant->id);

        User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Owner '.$name,
            'email' => "owner@{$slug}.test",
            'role' => Role::Owner->value,
            'password' => Hash::make('password'),
        ]);

        User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Staff '.$name,
            'email' => "staff@{$slug}.test",
            'role' => Role::Staff->value,
            'password' => Hash::make('password'),
        ]);

        foreach ($sensors as $s) {
            Sensor::create(array_merge(['tenant_id' => $tenant->id], $s));
        }

        $ruleSensor = Sensor::where('sensor_id', $rule['sensor_id'])->first();
        AlertRule::create([
            'tenant_id' => $tenant->id,
            'sensor_id' => $ruleSensor->id,
            'name' => 'Temp breach',
            'operator' => $rule['operator'],
            'threshold' => $rule['threshold'],
            'duration_minutes' => $rule['duration_minutes'],
            'is_active' => true,
        ]);

        $context->clear();

        return [
            'tenant_id' => $tenant->id,
            'name' => $name,
            'slug' => $slug,
            'sensor_key' => $rawKey,
        ];
    }
}
