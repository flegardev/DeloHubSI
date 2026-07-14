<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_jobs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('job_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'job_id'], 'saved_jobs_user_job_unique');
            $table->index(['user_id', 'created_at'], 'saved_jobs_user_created_idx');
            $table->index(['job_id', 'created_at'], 'saved_jobs_job_created_idx');
        });

        Schema::create('job_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('keywords', 255)->nullable();
            $table->enum('job_type', ['student', 'career'])->nullable();
            $table->enum('workplace', ['on_site', 'hybrid', 'remote'])->nullable();
            $table->foreignId('category_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained()->restrictOnDelete();
            $table->enum('frequency', ['daily', 'weekly']);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('next_run_at')->index('job_alerts_next_run_idx');
            $table->timestamp('last_sent_at')->nullable();
            $table->unsignedInteger('last_match_count')->default(0);
            $table->timestamps();

            $table->index(['user_id', 'is_active'], 'job_alerts_user_active_idx');
            $table->index(['is_active', 'next_run_at'], 'job_alerts_active_next_run_idx');
        });

        Schema::create('job_alert_matches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_alert_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['job_alert_id', 'job_id'], 'job_alert_matches_alert_job_unique');
            $table->index('job_id', 'job_alert_matches_job_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_alert_matches');
        Schema::dropIfExists('job_alerts');
        Schema::dropIfExists('saved_jobs');
    }
};
