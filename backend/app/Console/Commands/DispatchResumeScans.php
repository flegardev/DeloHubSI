<?php

namespace App\Console\Commands;

use App\Enums\ResumeScanStatus;
use App\Jobs\ScanResume;
use App\Models\Resume;
use Illuminate\Console\Command;

class DispatchResumeScans extends Command
{
    protected $signature = 'resumes:dispatch-scans {--limit= : Maximum scans to dispatch}';

    protected $description = 'Dispatch malware scans for quarantined resumes that are pending or retryable';

    public function handle(): int
    {
        $configuredLimit = (int) config('resumes.scanner.retry_batch_size', 100);
        $limitOption = $this->option('limit');
        $limit = $limitOption === null ? $configuredLimit : (int) $limitOption;

        if ($limit < 1 || $limit > 1000) {
            $this->error('The limit must be between 1 and 1000.');

            return self::INVALID;
        }

        $maximumAttempts = (int) config('resumes.scanner.maximum_attempts', 6);
        $resumeIds = Resume::query()
            ->whereIn('scan_status', [ResumeScanStatus::Pending->value, ResumeScanStatus::Error->value])
            ->where('scan_attempts', '<', $maximumAttempts)
            ->oldest()
            ->limit($limit)
            ->pluck('id');

        foreach ($resumeIds as $resumeId) {
            ScanResume::dispatch((int) $resumeId);
        }

        $this->info("Dispatched {$resumeIds->count()} resume scan(s).");

        return self::SUCCESS;
    }
}
