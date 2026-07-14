<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RequestIdentifierMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_forward_migration_removes_legacy_request_identifier_columns(): void
    {
        $this->assertRequestIdentifierColumnsAreAbsent();

        $migration = require database_path(
            'migrations/2026_07_14_000000_remove_request_identifiers_from_audit_records.php',
        );
        $migration->down();

        $this->assertTrue(Schema::hasColumn('audit_logs', 'ip_address'));
        $this->assertTrue(Schema::hasColumn('audit_logs', 'user_agent'));
        $this->assertTrue(Schema::hasColumn('policy_acceptances', 'ip_hash'));
        $this->assertTrue(Schema::hasColumn('policy_acceptances', 'user_agent_hash'));

        $migration->up();

        $this->assertRequestIdentifierColumnsAreAbsent();
    }

    public function test_forward_migration_removes_legacy_session_request_identifiers(): void
    {
        $migration = require database_path(
            'migrations/2026_07_14_010000_remove_session_request_identifiers.php',
        );
        $migration->down();

        $this->assertTrue(Schema::hasColumn('sessions', 'ip_address'));
        $this->assertTrue(Schema::hasColumn('sessions', 'user_agent'));

        $migration->up();

        $this->assertFalse(Schema::hasColumn('sessions', 'ip_address'));
        $this->assertFalse(Schema::hasColumn('sessions', 'user_agent'));
    }

    private function assertRequestIdentifierColumnsAreAbsent(): void
    {
        $this->assertFalse(Schema::hasColumn('audit_logs', 'ip_address'));
        $this->assertFalse(Schema::hasColumn('audit_logs', 'user_agent'));
        $this->assertFalse(Schema::hasColumn('policy_acceptances', 'ip_hash'));
        $this->assertFalse(Schema::hasColumn('policy_acceptances', 'user_agent_hash'));
        $this->assertFalse(Schema::hasColumn('sessions', 'ip_address'));
        $this->assertFalse(Schema::hasColumn('sessions', 'user_agent'));
    }
}
