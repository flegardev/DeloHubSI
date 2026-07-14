<?php

namespace Tests\Feature;

use App\Jobs\RecordWorkerHeartbeat;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RuntimeHeartbeatTest extends TestCase
{
    public function test_worker_job_records_a_short_lived_heartbeat(): void
    {
        RecordWorkerHeartbeat::dispatchSync();

        $lastSeen = (int) Cache::get('runtime.worker.last_seen');

        $this->assertGreaterThanOrEqual(now()->subSecond()->getTimestamp(), $lastSeen);
    }

    public function test_health_command_accepts_current_roles_and_rejects_stale_or_invalid_input(): void
    {
        Cache::put('runtime.scheduler.last_seen', now()->getTimestamp(), now()->addMinutes(10));

        $this->artisan('runtime:heartbeat-check', ['role' => 'scheduler', '--max-age' => 300])
            ->assertSuccessful();

        Cache::put('runtime.worker.last_seen', now()->subMinutes(6)->getTimestamp(), now()->addMinutes(10));

        $this->artisan('runtime:heartbeat-check', ['role' => 'worker', '--max-age' => 300])
            ->assertFailed();

        $this->artisan('runtime:heartbeat-check', ['role' => 'unknown'])
            ->assertExitCode(2);
    }

    public function test_runtime_heartbeat_is_registered_with_the_scheduler(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('runtime-heartbeat')
            ->assertSuccessful();
    }

    public function test_health_command_fails_cleanly_when_the_heartbeat_store_is_unavailable(): void
    {
        Cache::shouldReceive('get')->once()->andThrow(new \RuntimeException('connection details'));

        $this->artisan('runtime:heartbeat-check', ['role' => 'worker'])
            ->expectsOutput('The worker heartbeat store is unavailable.')
            ->assertFailed();
    }
}
