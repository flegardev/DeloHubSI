<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('candidate_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->enum('profile_type', ['student', 'career', 'both'])->index();
            $table->string('headline', 160)->nullable();
            $table->text('bio')->nullable();
            $table->string('phone', 40)->nullable();
            $table->timestamps();
        });

        Schema::create('student_profiles', function (Blueprint $table): void {
            $table->foreignId('candidate_profile_id')->primary()->constrained('candidate_profiles')->cascadeOnDelete();
            $table->string('school_name');
            $table->string('study_program');
            $table->date('student_status_valid_until')->nullable();
            $table->timestamps();
        });

        Schema::create('career_profiles', function (Blueprint $table): void {
            $table->foreignId('candidate_profile_id')->primary()->constrained('candidate_profiles')->cascadeOnDelete();
            $table->string('current_title');
            $table->unsignedTinyInteger('years_experience')->nullable();
            $table->string('education_level')->nullable();
            $table->enum('desired_workplace', ['on_site', 'hybrid', 'remote'])->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('career_profiles');
        Schema::dropIfExists('student_profiles');
        Schema::dropIfExists('candidate_profiles');
    }
};
