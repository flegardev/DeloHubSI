<?php

namespace App\Console\Commands;

use App\Services\Search\JobSearchProjector;
use Illuminate\Console\Command;

final class SyncJobSearch extends Command
{
    protected $signature = 'jobs:search-sync {job : Numeric job ID}';

    protected $description = 'Synchronize one public job document with Elasticsearch';

    public function handle(JobSearchProjector $projector): int
    {
        $jobId = filter_var($this->argument('job'), FILTER_VALIDATE_INT);

        if (! is_int($jobId) || $jobId < 1) {
            $this->error('The job argument must be a positive integer.');

            return self::INVALID;
        }

        $projector->sync($jobId);
        $this->info("Synchronized search document for job {$jobId}.");

        return self::SUCCESS;
    }
}
