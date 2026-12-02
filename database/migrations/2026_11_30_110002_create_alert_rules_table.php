<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sensor_id')->constrained()->cascadeOnDelete();
            $table->string('name')->nullable();
            // Condition operator: '>' or '<'.
            $table->string('operator', 2);
            $table->decimal('threshold', 8, 2);
            // 0 means trigger immediately.
            $table->unsignedInteger('duration_minutes')->default(0);
            $table->boolean('is_active')->default(true);

            // State-machine bookkeeping kept on the rule itself.
            $table->string('current_state', 16)->default('OK'); // OK | ALERTING
            // When the breach window started (reading timestamp of the first
            // breaching reading in the current streak). Null when not breaching.
            $table->timestamp('breach_started_at')->nullable();
            // Highest reading timestamp already applied to the state machine,
            // used to keep out-of-order readings from driving transitions.
            $table->timestamp('last_evaluated_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'current_state']);
            $table->index(['sensor_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_rules');
    }
};
