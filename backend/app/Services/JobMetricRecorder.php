<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class JobMetricRecorder
{
    public function recordView(int $jobId): void
    {
        $this->increment($jobId, 'views');
    }

    public function recordApplication(int $jobId): void
    {
        $this->increment($jobId, 'applications');
    }

    private function increment(int $jobId, string $column): void
    {
        if (! in_array($column, ['views', 'applications'], true)) {
            throw new InvalidArgumentException('Unsupported job metric.');
        }

        $now = now();
        $views = $column === 'views' ? 1 : 0;
        $applications = $column === 'applications' ? 1 : 0;

        DB::affectingStatement(
            "INSERT INTO job_daily_metrics
                (job_id, metric_date, views, applications, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?)
             ON CONFLICT (job_id, metric_date) DO UPDATE SET
                {$column} = job_daily_metrics.{$column} + 1,
                updated_at = excluded.updated_at",
            [$jobId, today()->toDateString(), $views, $applications, $now, $now],
        );
    }
}
