<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class PurgePrivacyErasureTrash extends Command
{
    protected $signature = 'privacy:purge-erasure-trash {--hours= : Minimum file age in hours}';

    protected $description = 'Delete staged private files left behind by completed account erasure';

    public function handle(): int
    {
        $hours = (int) ($this->option('hours') ?: config('privacy.erasure_trash_retention_hours', 24));

        if ($hours < 1 || $hours > 8760) {
            $this->error('The hours value must be between 1 and 8760.');

            return self::INVALID;
        }

        $disk = (string) config('resumes.disk', 'local');
        $directory = trim((string) config('privacy.erasure_trash_directory'), '/');
        $threshold = now()->subHours($hours)->getTimestamp();
        $deleted = 0;
        $failed = 0;

        foreach (Storage::disk($disk)->allFiles($directory) as $path) {
            try {
                if (Storage::disk($disk)->lastModified($path) > $threshold) {
                    continue;
                }

                if (Storage::disk($disk)->delete($path)) {
                    $deleted++;
                } else {
                    $failed++;
                }
            } catch (Throwable $exception) {
                report(new RuntimeException("Privacy-erasure cleanup failed for {$path}.", 0, $exception));
                $failed++;
            }
        }

        $this->info("Deleted {$deleted} staged privacy file(s); {$failed} failed.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
