<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columns = array_values(array_filter(
            ['ip_address', 'user_agent'],
            fn (string $column): bool => Schema::hasColumn('sessions', $column),
        ));

        if ($columns !== []) {
            Schema::table('sessions', function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('sessions', 'ip_address') || ! Schema::hasColumn('sessions', 'user_agent')) {
            Schema::table('sessions', function (Blueprint $table): void {
                if (! Schema::hasColumn('sessions', 'ip_address')) {
                    $table->string('ip_address', 45)->nullable();
                }

                if (! Schema::hasColumn('sessions', 'user_agent')) {
                    $table->text('user_agent')->nullable();
                }
            });
        }
    }
};
