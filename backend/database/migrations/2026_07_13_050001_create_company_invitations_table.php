<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('email');
            $table->string('role', 32)->default('manager');
            $table->char('token_hash', 64)->unique();
            $table->char('active_key', 64)->nullable()->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'created_at'], 'company_invitations_company_created_idx');
            $table->index(['company_id', 'expires_at'], 'company_invitations_company_expires_idx');
            $table->index(['email', 'expires_at'], 'company_invitations_email_expires_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_invitations');
    }
};
