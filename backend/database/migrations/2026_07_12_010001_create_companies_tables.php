<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('registration_number')->nullable()->unique();
            $table->text('description')->nullable();
            $table->string('website_url', 2048)->nullable();
            $table->string('logo_url', 2048)->nullable();
            $table->enum('verification_status', ['pending', 'verified', 'rejected'])
                ->default('pending')
                ->index();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('company_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('role', ['owner', 'manager'])->default('manager');
            $table->timestamps();

            $table->unique(['company_id', 'user_id']);
            $table->index(['user_id', 'company_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_members');
        Schema::dropIfExists('companies');
    }
};
