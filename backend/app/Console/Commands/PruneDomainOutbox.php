<?php

namespace App\Console\Commands;

use App\Models\DomainOutboxEvent;
use Illuminate\Console\Command;

final class PruneDomainOutbox extends Command
{
    protected $signature = 'outbox:prune {--days=}';

    protected $description = 'Delete confirmed domain outbox rows older than the retention window';

    public function handle(): int
    {
        $value = $this->option('days');
        $days = $value === null
            ? (int) config('outbox.retention_days', 30)
            : filter_var($value, FILTER_VALIDATE_INT);

        if (! is_int($days) || $days < 1 || $days > 3650) {
            $this->error('The --days option must be an integer between 1 and 3650.');

            return self::INVALID;
        }

        $cutoff = now()->subDays($days);
        $deleted = 0;

        do {
            $ids = DomainOutboxEvent::query()
                ->whereNotNull('published_at')
                ->where('published_at', '<', $cutoff)
                ->orderBy('published_at')
                ->limit(1000)
                ->pluck('id');
            $count = $ids->isEmpty()
                ? 0
                : DomainOutboxEvent::query()->whereKey($ids)->delete();
            $deleted += $count;
        } while ($count === 1000);

        $this->info("Pruned {$deleted} confirmed domain event(s). Unpublished rows were retained.");

        return self::SUCCESS;
    }
}
