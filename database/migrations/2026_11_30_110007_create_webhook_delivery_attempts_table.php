<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per individual HTTP attempt — the per-attempt delivery log.
        Schema::create('webhook_delivery_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('webhook_delivery_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('attempt_number');
            $table->string('status', 16); // success | failed
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->text('error')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamp('created_at');

            // Explicit short name: the auto-generated one exceeds MySQL's
            // 64-character identifier limit.
            $table->index(['webhook_delivery_id', 'attempt_number'], 'wda_delivery_attempt_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_delivery_attempts');
    }
};
