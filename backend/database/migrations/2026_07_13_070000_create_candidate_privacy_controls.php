<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('locale', 5)->default('sl')->after('password');
            $table->timestamp('processing_restricted_at')->nullable()->index()->after('remember_token');
            $table->timestamp('anonymized_at')->nullable()->index()->after('processing_restricted_at');
        });

        Schema::table('resumes', function (Blueprint $table): void {
            $table->timestamp('erased_at')->nullable()->index()->after('is_default');
        });

        Schema::create('policy_acceptances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->enum('policy', ['privacy', 'terms']);
            $table->string('version', 32);
            $table->timestamp('accepted_at');
            $table->timestamps();

            $table->unique(['user_id', 'policy', 'version'], 'policy_acceptances_user_policy_version_unique');
            $table->index(['policy', 'version', 'accepted_at'], 'policy_acceptances_policy_version_accepted_idx');
        });

        Schema::create('privacy_requests', function (Blueprint $table): void {
            $table->id();
            $table->uuid('reference')->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->enum('type', ['export', 'restriction', 'erasure']);
            $table->enum('status', ['pending', 'processing', 'completed', 'rejected', 'cancelled']);
            $table->string('active_key', 255)->nullable()->unique();
            $table->string('outcome_code', 80)->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'requested_at'], 'privacy_requests_user_requested_idx');
            $table->index(['status', 'requested_at'], 'privacy_requests_status_requested_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('privacy_requests');
        Schema::dropIfExists('policy_acceptances');

        Schema::table('resumes', function (Blueprint $table): void {
            $table->dropColumn('erased_at');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['locale', 'processing_restricted_at', 'anonymized_at']);
        });
    }
};
