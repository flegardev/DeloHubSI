<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jobs', function (Blueprint $table): void {
            $table->timestamp('expired_at')->nullable();
            $table->index('expired_at', 'jobs_expired_at_idx');
            $table->index(['status', 'expires_at'], 'jobs_status_expires_at_idx');
        });
    }

    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $table): void {
            $table->dropIndex('jobs_status_expires_at_idx');
            $table->dropIndex('jobs_expired_at_idx');
            $table->dropColumn('expired_at');
        });
    }
};
