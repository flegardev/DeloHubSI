<?php

namespace App\Jobs;

use App\Services\Search\JobSearchProjector;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class SyncJobSearchDocument implements ShouldBeUniqueUntilProcessing, ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [10, 60, 180, 300];

    public int $timeout = 30;

    public int $uniqueFor = 300;

    public function __construct(public readonly int $jobId)
    {
        $this->onQueue('search');
    }

    public function uniqueId(): string
    {
        return (string) $this->jobId;
    }

    public function handle(JobSearchProjector $projector): void
    {
        $projector->sync($this->jobId);
    }
}
