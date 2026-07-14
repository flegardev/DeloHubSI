<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jobs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->enum('type', ['student', 'career'])->index();
            $table->enum('status', ['draft', 'published', 'paused', 'closed'])
                ->default('draft')
                ->index();
            $table->enum('workplace', ['on_site', 'hybrid', 'remote'])->index();
            $table->string('slug')->unique();
            $table->string('title', 160);
            $table->text('description');
            $table->boolean('featured')->default(false)->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->date('expires_at')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'type', 'published_at']);
            $table->index(['status', 'location_id', 'published_at']);
            $table->index(['status', 'category_id', 'published_at']);
            $table->index(['status', 'workplace', 'published_at']);
        });

        Schema::create('student_job_details', function (Blueprint $table): void {
            $table->foreignId('job_id')->primary()->constrained('jobs')->cascadeOnDelete();
            $table->decimal('gross_hourly_rate', 8, 2);
            $table->decimal('estimated_net_hourly_rate', 8, 2)->nullable();
            $table->unsignedTinyInteger('weekly_hours')->nullable();
            $table->string('schedule', 255)->nullable();
            $table->boolean('student_status_required')->default(true);
            $table->unsignedTinyInteger('minimum_age')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->enum('work_type', ['temporary', 'recurring'])->default('temporary');
            $table->boolean('referral_required')->default(true);
            $table->boolean('paid_training')->default(false);
            $table->timestamps();
        });

        Schema::create('career_job_details', function (Blueprint $table): void {
            $table->foreignId('job_id')->primary()->constrained('jobs')->cascadeOnDelete();
            $table->decimal('salary_min', 12, 2)->nullable();
            $table->decimal('salary_max', 12, 2)->nullable();
            $table->enum('salary_basis', ['monthly', 'annual']);
            $table->enum('salary_type', ['gross', 'net'])->default('gross');
            $table->enum('employment_type', ['full_time', 'part_time']);
            $table->enum('contract_type', ['permanent', 'fixed_term']);
            $table->enum('seniority_level', ['entry', 'mid', 'senior', 'lead']);
            $table->unsignedTinyInteger('experience_years')->nullable();
            $table->string('education_level')->nullable();
            $table->boolean('visa_support')->default(false);
            $table->json('benefits')->nullable();
            $table->unsignedTinyInteger('probation_months')->nullable();
            $table->date('application_deadline')->nullable();
            $table->timestamps();
        });

        Schema::create('job_skill', function (Blueprint $table): void {
            $table->foreignId('job_id')->constrained('jobs')->cascadeOnDelete();
            $table->foreignId('skill_id')->constrained('skills')->restrictOnDelete();
            $table->primary(['job_id', 'skill_id']);
            $table->index(['skill_id', 'job_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_skill');
        Schema::dropIfExists('career_job_details');
        Schema::dropIfExists('student_job_details');
        Schema::dropIfExists('jobs');
    }
};
