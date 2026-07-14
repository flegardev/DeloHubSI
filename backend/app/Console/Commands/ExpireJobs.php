<?php

namespace App\Console\Commands;

use App\Enums\JobStatus;
use App\Models\Job;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireJobs extends Command
{
    protected $signature = 'jobs:expire {--chunk=100 : Jobs loaded per database chunk (1-1000)}';

    protected $description = 'Close published or paused jobs whose expiration date has passed';

    public function __construct(private readonly AuditLogger $auditLogger)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $chunkSize = filter_var($this->option('chunk'), FILTER_VALIDATE_INT);

        if ($chunkSize === false || $chunkSize < 1 || $chunkSize > 1000) {
            $this->error('The --chunk option must be an integer between 1 and 1000.');

            return self::INVALID;
        }

        $expired = 0;

        Job::query()
            ->whereIn('status', [JobStatus::Published->value, JobStatus::Paused->value])
            ->whereNull('expired_at')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', today()->toDateString())
            ->select('id')
            ->orderBy('id')
            ->chunkById($chunkSize, function ($jobs) use (&$expired): void {
                foreach ($jobs as $job) {
                    if ($this->expireJob($job->id)) {
                        $expired++;
                    }
                }
            });

        $this->info("Expired {$expired} jobs.");

        return self::SUCCESS;
    }

    private function expireJob(int $jobId): bool
    {
        return DB::transaction(function () use ($jobId): bool {
            $job = Job::query()->lockForUpdate()->find($jobId);

            if (
                $job === null
                || $job->expired_at !== null
                || ! in_array($job->status, [JobStatus::Published, JobStatus::Paused], true)
                || $job->expires_at === null
                || ! $job->expires_at->isBefore(today())
            ) {
                return false;
            }

            $from = $job->status;
            $job->forceFill([
                'status' => JobStatus::Closed,
                'publicly_available_at' => null,
                'expired_at' => now(),
            ])->save();

            $this->auditLogger->record(
                null,
                'job.expired',
                $job,
                [
                    'from' => $from->value,
                    'to' => JobStatus::Closed->value,
                    'expires_at' => $job->expires_at->toDateString(),
                ],
            );

            return true;
        });
    }
}
