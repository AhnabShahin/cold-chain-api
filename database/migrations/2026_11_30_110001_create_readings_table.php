<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sensor_id')->constrained()->cascadeOnDelete();
            $table->decimal('value', 8, 2);
            // The reading's own timestamp (NOT arrival time). All alert
            // evaluation and ordering uses this column.
            $table->timestamp('recorded_at');
            $table->timestamps();

            // Idempotency: the same (sensor, timestamp) can only be stored once,
            // so duplicate readings are rejected at the database level.
            $table->unique(['sensor_id', 'recorded_at']);
            // Main query path: readings for a sensor over a time window.
            $table->index(['sensor_id', 'recorded_at']);
            $table->index(['tenant_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('readings');
    }
};
