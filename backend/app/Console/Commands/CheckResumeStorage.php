<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class CheckResumeStorage extends Command
{
    protected $signature = 'resumes:storage-check';

    protected $description = 'Verify private resume storage write, read, and delete behavior';

    public function handle(): int
    {
        $disk = (string) config('resumes.disk', 'local');
        $configuration = config("filesystems.disks.{$disk}");

        if (! is_array($configuration) || $disk === 'public' || ($configuration['visibility'] ?? null) === 'public') {
            $this->error('Resume storage is not configured as a private disk.');

            return self::FAILURE;
        }

        $path = '.health/resume-storage-'.Str::uuid()->toString();
        $payload = 'DeloHub SI private storage check '.Str::random(24);

        try {
            if (! Storage::disk($disk)->put($path, $payload)) {
                throw new RuntimeException('write failed');
            }

            if (Storage::disk($disk)->get($path) !== $payload) {
                throw new RuntimeException('read verification failed');
            }

            if (! Storage::disk($disk)->delete($path)) {
                throw new RuntimeException('cleanup failed');
            }
        } catch (Throwable $exception) {
            Storage::disk($disk)->delete($path);
            $this->error("Resume storage check failed on {$disk}: {$exception->getMessage()}");

            return self::FAILURE;
        }

        $this->info("Resume storage check passed on private disk {$disk}.");

        return self::SUCCESS;
    }
}
