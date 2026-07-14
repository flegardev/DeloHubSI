<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class CheckRuntimeHeartbeat extends Command
{
    protected $signature = 'runtime:heartbeat-check
        {role : Runtime role to check: worker or scheduler}
        {--max-age=300 : Maximum accepted heartbeat age in seconds}';

    protected $description = 'Fail unless the selected runtime role has recorded a recent heartbeat';

    public function handle(): int
    {
        $role = (string) $this->argument('role');
        $maxAge = filter_var($this->option('max-age'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 3600],
        ]);

        if (! in_array($role, ['worker', 'scheduler'], true) || $maxAge === false) {
            $this->error('Role must be worker or scheduler and --max-age must be between 1 and 3600 seconds.');

            return self::INVALID;
        }

        try {
            $lastSeen = (int) Cache::get("runtime.{$role}.last_seen", 0);
        } catch (Throwable) {
            $this->error("The {$role} heartbeat store is unavailable.");

            return self::FAILURE;
        }

        if ($lastSeen <= 0 || now()->getTimestamp() - $lastSeen > $maxAge) {
            $this->error("The {$role} heartbeat is missing or stale.");

            return self::FAILURE;
        }

        $this->info("The {$role} heartbeat is current.");

        return self::SUCCESS;
    }
}
