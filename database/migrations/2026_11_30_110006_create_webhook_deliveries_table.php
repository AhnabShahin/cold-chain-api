<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One delivery = one event aimed at one endpoint. Tracks the current
        // delivery status and retry bookkeeping.
        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('webhook_event_id');
            $table->foreignId('webhook_endpoint_id')->constrained()->cascadeOnDelete();
            $table->string('status', 16)->default('pending'); // pending | delivered | failed
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('max_attempts')->default(6);
            $table->unsignedSmallInteger('last_response_code')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->foreign('webhook_event_id')->references('id')->on('webhook_events')->cascadeOnDelete();
            $table->index(['tenant_id', 'status']);
            $table->index(['webhook_endpoint_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
    }
};
