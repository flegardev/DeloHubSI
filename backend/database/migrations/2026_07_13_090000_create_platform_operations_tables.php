<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('suspended_at')->nullable()->index()->after('anonymized_at');
            $table->text('suspension_reason')->nullable()->after('suspended_at');
            $table->foreignId('suspended_by')->nullable()->after('suspension_reason')
                ->constrained('users')->nullOnDelete();
        });

        Schema::create('application_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('application_id')->constrained('applications')->restrictOnDelete();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['application_id', 'created_at'], 'application_messages_application_created_idx');
            $table->index(['sender_id', 'read_at'], 'application_messages_sender_read_idx');
        });

        Schema::create('reports', function (Blueprint $table): void {
            $table->id();
            $table->uuid('reference')->unique();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('target_type', 32);
            $table->unsignedBigInteger('target_id');
            $table->string('category', 32);
            $table->text('details');
            $table->string('status', 24)->default('open');
            $table->string('active_key', 255)->nullable()->unique();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('resolution_note')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at'], 'reports_status_created_idx');
            $table->index(['target_type', 'target_id'], 'reports_target_idx');
            $table->index(['reporter_id', 'created_at'], 'reports_reporter_created_idx');
        });

        Schema::create('job_daily_metrics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_id')->constrained('jobs')->cascadeOnDelete();
            $table->date('metric_date');
            $table->unsignedBigInteger('views')->default(0);
            $table->unsignedBigInteger('applications')->default(0);
            $table->timestamps();

            $table->unique(['job_id', 'metric_date'], 'job_daily_metrics_job_date_unique');
            $table->index(['metric_date', 'job_id'], 'job_daily_metrics_date_job_idx');
        });

        Schema::create('platform_settings', function (Blueprint $table): void {
            $table->string('key', 80)->primary();
            $table->json('value');
            $table->boolean('is_public')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $now = now();
        DB::table('platform_settings')->insert([
            ['key' => 'support_email', 'value' => json_encode('support@delohub.si'), 'is_public' => true, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'maintenance_banner', 'value' => json_encode(null), 'is_public' => true, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'job_default_expiry_days', 'value' => json_encode(30), 'is_public' => false, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'max_active_job_alerts', 'value' => json_encode(20), 'is_public' => false, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'application_retention_days', 'value' => json_encode(730), 'is_public' => false, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('job_daily_metrics');
        Schema::dropIfExists('reports');
        Schema::dropIfExists('application_messages');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('suspended_by');
            $table->dropColumn(['suspended_at', 'suspension_reason']);
        });
    }
};
