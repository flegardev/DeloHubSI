<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('candidate_profile_id')->constrained('candidate_profiles')->restrictOnDelete();
            $table->foreignId('job_id')->constrained('jobs')->restrictOnDelete();
            $table->foreignId('resume_id')->constrained('resumes')->restrictOnDelete();
            $table->enum('status', ['submitted', 'reviewing', 'shortlisted', 'interview', 'offer', 'hired', 'rejected', 'withdrawn'])
                ->default('submitted');
            $table->text('cover_message')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();

            $table->unique(['candidate_profile_id', 'job_id'], 'applications_candidate_job_unique');
            $table->index(['job_id', 'status', 'created_at'], 'applications_job_status_created_idx');
            $table->index(['candidate_profile_id', 'status', 'created_at'], 'applications_candidate_status_created_idx');
        });

        Schema::create('application_status_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('application_id')->constrained('applications')->restrictOnDelete();
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->enum('from_status', ['submitted', 'reviewing', 'shortlisted', 'interview', 'offer', 'hired', 'rejected', 'withdrawn'])->nullable();
            $table->enum('to_status', ['submitted', 'reviewing', 'shortlisted', 'interview', 'offer', 'hired', 'rejected', 'withdrawn']);
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['application_id', 'created_at'], 'application_history_application_created_idx');
        });

        Schema::create('application_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('application_id')->constrained('applications')->restrictOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index(['application_id', 'created_at'], 'application_notes_application_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_notes');
        Schema::dropIfExists('application_status_history');
        Schema::dropIfExists('applications');
    }
};
