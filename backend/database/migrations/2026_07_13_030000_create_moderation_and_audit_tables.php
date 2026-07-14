<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jobs', function (Blueprint $table): void {
            $table->enum('moderation_status', ['pending', 'approved', 'rejected'])
                ->default('pending')
                ->index();
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('moderated_at')->nullable();
            $table->text('moderation_note')->nullable();
            $table->index(
                ['moderation_status', 'status', 'created_at'],
                'jobs_moderation_status_created_idx',
            );
        });

        Schema::create('company_verifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('status', ['pending', 'verified', 'rejected'])->default('pending');
            $table->text('submission_note')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(
                ['company_id', 'status', 'created_at'],
                'company_verifications_company_status_created_idx',
            );
            $table->index(['status', 'submitted_at'], 'company_verifications_status_submitted_idx');
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 120);
            $table->string('auditable_type', 120);
            $table->unsignedBigInteger('auditable_id');
            $table->json('context')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['actor_id', 'created_at'], 'audit_logs_actor_created_idx');
            $table->index(['action', 'created_at'], 'audit_logs_action_created_idx');
            $table->index(
                ['auditable_type', 'auditable_id', 'created_at'],
                'audit_logs_auditable_created_idx',
            );
        });

        $now = now();
        DB::table('jobs')
            ->where('status', 'published')
            ->update([
                'moderation_status' => 'approved',
                'moderated_at' => $now,
            ]);

        DB::table('companies')
            ->orderBy('id')
            ->eachById(function (object $company) use ($now): void {
                $submitterId = DB::table('company_members')
                    ->where('company_id', $company->id)
                    ->orderByRaw("CASE WHEN role = 'owner' THEN 0 ELSE 1 END")
                    ->orderBy('id')
                    ->value('user_id');

                $reviewedAt = $company->verification_status === 'pending'
                    ? null
                    : ($company->verified_at ?? $company->updated_at ?? $now);

                DB::table('company_verifications')->insert([
                    'company_id' => $company->id,
                    'submitted_by' => $submitterId,
                    'reviewed_by' => null,
                    'status' => $company->verification_status,
                    'submission_note' => null,
                    'review_note' => null,
                    'submitted_at' => $company->created_at ?? $now,
                    'reviewed_at' => $reviewedAt,
                    'created_at' => $company->created_at ?? $now,
                    'updated_at' => $company->updated_at ?? $now,
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('company_verifications');

        Schema::table('jobs', function (Blueprint $table): void {
            $table->dropIndex('jobs_moderation_status_created_idx');
            $table->dropIndex('jobs_moderation_status_index');
            $table->dropConstrainedForeignId('moderated_by');
            $table->dropColumn([
                'moderation_status',
                'moderated_at',
                'moderation_note',
            ]);
        });
    }
};
