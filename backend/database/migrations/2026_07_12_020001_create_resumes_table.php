<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resumes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('candidate_profile_id')->constrained('candidate_profiles')->restrictOnDelete();
            $table->string('display_name', 120);
            $table->string('original_filename');
            $table->string('disk', 64);
            $table->string('path', 512)->unique();
            $table->string('mime_type', 127);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64)->index();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['candidate_profile_id', 'is_default', 'deleted_at'], 'resumes_candidate_default_deleted_idx');
            $table->index(['candidate_profile_id', 'created_at'], 'resumes_candidate_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resumes');
    }
};
