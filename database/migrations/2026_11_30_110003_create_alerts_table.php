<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per alert episode (history). A row with ended_at = null is an
        // active ALERTING episode; once ended_at is set it is RESOLVED.
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('alert_rule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sensor_id')->constrained()->cascadeOnDelete();
            $table->string('state', 16); // ALERTING | RESOLVED
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            // The reading value that pushed the rule into ALERTING.
            $table->decimal('triggered_value', 8, 2);
            $table->timestamps();

            $table->index(['tenant_id', 'state']);
            $table->index(['alert_rule_id', 'ended_at']);
            $table->index(['sensor_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
