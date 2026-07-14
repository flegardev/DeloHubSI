<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('domain_outbox_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('event_type', 120);
            $table->string('aggregate_type', 80);
            $table->unsignedBigInteger('aggregate_id');
            $table->json('payload');
            $table->timestamp('occurred_at');
            $table->timestamp('available_at');
            $table->timestamp('reserved_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('last_error', 255)->nullable();
            $table->timestamps();

            $table->index(
                ['published_at', 'available_at', 'reserved_at', 'occurred_at'],
                'domain_outbox_pending_idx',
            );
            $table->index(
                ['aggregate_type', 'aggregate_id', 'occurred_at'],
                'domain_outbox_aggregate_idx',
            );
            $table->index(['event_type', 'occurred_at'], 'domain_outbox_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domain_outbox_events');
    }
};
