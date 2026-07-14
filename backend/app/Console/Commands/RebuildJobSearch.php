<?php

namespace App\Console\Commands;

use App\Contracts\JobSearchIndex;
use App\Models\Job;
use App\Services\Search\JobSearchProjector;
use Illuminate\Console\Command;

final class RebuildJobSearch extends Command
{
    protected $signature = 'jobs:search-rebuild {--chunk=100}';

    protected $description = 'Recreate and rebuild the public Elasticsearch jobs index';

    public function handle(JobSearchIndex $index, JobSearchProjector $projector): int
    {
        $chunk = filter_var($this->option('chunk'), FILTER_VALIDATE_INT);

        if (! is_int($chunk) || $chunk < 1 || $chunk > 1000) {
            $this->error('The --chunk option must be an integer between 1 and 1000.');

            return self::INVALID;
        }

        $index->recreate();
        $count = 0;

        Job::query()
            ->publiclyVisible()
            ->select('jobs.id')
            ->chunkById($chunk, function ($jobs) use ($projector, &$count): void {
                foreach ($jobs as $job) {
                    $projector->sync($job->id);
                    $count++;
                }
            });

        $this->info("Rebuilt {$count} public job document(s).");

        return self::SUCCESS;
    }
}
