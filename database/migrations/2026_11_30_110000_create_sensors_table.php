<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sensors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            // The tenant-facing identifier, e.g. "fridge-01".
            $table->string('sensor_id');
            $table->string('name');
            $table->string('location')->nullable();
            $table->string('unit', 16)->default('°C');
            $table->unsignedInteger('offline_after_minutes')->default(30);

            // Denormalised state used by sensor-status reporting and the
            // offline-detection scheduled job.
            $table->timestamp('last_reading_at')->nullable();
            $table->boolean('is_offline')->default(false);
            $table->timestamps();

            // A sensor_id is unique only within a tenant.
            $table->unique(['tenant_id', 'sensor_id']);
            $table->index(['tenant_id', 'is_offline']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sensors');
    }
};
