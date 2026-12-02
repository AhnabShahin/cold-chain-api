<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The canonical event. One event fans out to many deliveries (one per
        // subscribed endpoint). The event id is stable and reused on every
        // retry so receivers can de-duplicate.
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->string('id')->primary(); // e.g. "evt_01HZX4K9..."
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('type'); // alert.triggered | alert.resolved | sensor.offline
            $table->json('payload');
            $table->timestamp('created_at');

            $table->index(['tenant_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};
