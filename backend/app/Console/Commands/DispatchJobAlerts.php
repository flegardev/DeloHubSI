<?php

namespace App\Console\Commands;

use App\Jobs\DeliverJobAlert;
use App\Models\JobAlert;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class DispatchJobAlerts extends Command
{
    protected $signature = 'job-alerts:dispatch';

    protected $description = 'Queue delivery jobs for due candidate job alerts';

    public function handle(): int
    {
        $considered = 0;

        JobAlert::query()
            ->where('is_active', true)
            ->where('next_run_at', '<=', now())
            ->whereHas('user', fn (Builder $users): Builder => $users->whereNotNull('email_verified_at'))
            ->select('id')
            ->orderBy('id')
            ->chunkById(100, function ($alerts) use (&$considered): void {
                foreach ($alerts as $alert) {
                    DeliverJobAlert::dispatch($alert->id);
                    $considered++;
                }
            });

        $this->info("Dispatched up to {$considered} due job alerts.");

        return self::SUCCESS;
    }
}
