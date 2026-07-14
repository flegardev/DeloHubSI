<?php

namespace App\Jobs;

use App\Contracts\MalwareScanner;
use App\Enums\ResumeScanStatus;
use App\Models\Resume;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ScanResume implements ShouldBeEncrypted, ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    public int $uniqueFor = 600;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public function __construct(public readonly int $resumeId)
    {
        $this->onQueue('security')->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->resumeId;
    }

    public function handle(MalwareScanner $scanner): void
    {
        $resume = Resume::withTrashed()->find($this->resumeId);

        if ($resume === null || $resume->trashed() || $resume->erased_at !== null) {
            return;
        }

        if (in_array($resume->scan_status, [ResumeScanStatus::Clean, ResumeScanStatus::Infected], true)) {
            return;
        }

        $resume->forceFill([
            'scan_status' => ResumeScanStatus::Pending,
            'scan_attempts' => $resume->scan_attempts + 1,
            'scan_error' => null,
        ])->save();

        try {
            $stream = Storage::disk($resume->disk)->readStream($resume->path);

            if (! is_resource($stream)) {
                throw new RuntimeException('The quarantined resume is unavailable.');
            }

            try {
                $result = $scanner->scan($stream);
            } finally {
                fclose($stream);
            }

            if (! $result->clean) {
                $this->markInfected($resume, $scanner->name(), $result->signature);

                return;
            }

            $this->releaseCleanFile($resume, $scanner->name());
        } catch (Throwable $exception) {
            $this->markError($exception);

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        if ($exception !== null) {
            $this->markError($exception);
        }
    }

    private function markInfected(Resume $resume, string $engine, ?string $signature): void
    {
        $resume->forceFill([
            'scan_status' => ResumeScanStatus::Infected,
            'scanned_at' => now(),
            'scan_engine' => $engine,
            'malware_signature' => Str::limit((string) $signature, 255, ''),
            'scan_error' => null,
        ])->save();
    }

    private function releaseCleanFile(Resume $resume, string $engine): void
    {
        $extension = Str::lower(pathinfo($resume->original_filename, PATHINFO_EXTENSION));
        $extension = in_array($extension, ['pdf', 'doc', 'docx'], true) ? $extension : 'bin';
        $destination = "resumes/{$resume->candidate_profile_id}/".Str::uuid()->toString().'.'.$extension;

        if (! Storage::disk($resume->disk)->move($resume->path, $destination)) {
            throw new RuntimeException('The scanned resume could not leave quarantine.');
        }

        try {
            DB::transaction(function () use ($resume, $engine, $destination): void {
                $locked = Resume::withTrashed()->lockForUpdate()->findOrFail($resume->id);

                if ($locked->trashed() || $locked->erased_at !== null) {
                    Storage::disk($locked->disk)->delete($destination);

                    return;
                }

                $locked->forceFill([
                    'path' => $destination,
                    'scan_status' => ResumeScanStatus::Clean,
                    'quarantined_at' => null,
                    'scanned_at' => now(),
                    'scan_engine' => $engine,
                    'malware_signature' => null,
                    'scan_error' => null,
                ])->save();
            });
        } catch (Throwable $exception) {
            Storage::disk($resume->disk)->move($destination, $resume->path);

            throw $exception;
        }
    }

    private function markError(Throwable $exception): void
    {
        Resume::withTrashed()
            ->whereKey($this->resumeId)
            ->whereNull('deleted_at')
            ->whereNull('erased_at')
            ->update([
                'scan_status' => ResumeScanStatus::Error->value,
                'scan_error' => Str::limit($exception->getMessage(), 1000, ''),
                'updated_at' => now(),
            ]);
    }
}
