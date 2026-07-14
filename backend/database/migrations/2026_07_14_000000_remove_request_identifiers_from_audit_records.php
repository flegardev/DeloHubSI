<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->dropColumnsIfPresent('audit_logs', ['ip_address', 'user_agent']);
        $this->dropColumnsIfPresent('policy_acceptances', ['ip_hash', 'user_agent_hash']);
    }

    public function down(): void
    {
        if (! Schema::hasColumn('audit_logs', 'ip_address') || ! Schema::hasColumn('audit_logs', 'user_agent')) {
            Schema::table('audit_logs', function (Blueprint $table): void {
                if (! Schema::hasColumn('audit_logs', 'ip_address')) {
                    $table->string('ip_address', 45)->nullable();
                }

                if (! Schema::hasColumn('audit_logs', 'user_agent')) {
                    $table->string('user_agent', 512)->nullable();
                }
            });
        }

        if (! Schema::hasColumn('policy_acceptances', 'ip_hash') || ! Schema::hasColumn('policy_acceptances', 'user_agent_hash')) {
            Schema::table('policy_acceptances', function (Blueprint $table): void {
                if (! Schema::hasColumn('policy_acceptances', 'ip_hash')) {
                    $table->char('ip_hash', 64)->nullable();
                }

                if (! Schema::hasColumn('policy_acceptances', 'user_agent_hash')) {
                    $table->char('user_agent_hash', 64)->nullable();
                }
            });
        }
    }

    /** @param list<string> $columns */
    private function dropColumnsIfPresent(string $tableName, array $columns): void
    {
        $existingColumns = array_values(array_filter(
            $columns,
            fn (string $column): bool => Schema::hasColumn($tableName, $column),
        ));

        if ($existingColumns === []) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($existingColumns): void {
            $table->dropColumn($existingColumns);
        });
    }
};
