<?php

namespace App\Jobs;

use App\Models\Job;
use App\Models\JobAlert;
use App\Models\JobAlertMatch;
use App\Notifications\JobAlertMatchesNotification;
use App\Services\JobAlertMatcher;
use App\Services\JobAlertSchedule;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class DeliverJobAlert implements ShouldBeUnique, ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public int $timeout = 60;

    public function __construct(public readonly int $alertId)
    {
        $this->onQueue('notifications');
    }

    public function uniqueId(): string
    {
        return (string) $this->alertId;
    }

    public function handle(JobAlertMatcher $matcher, JobAlertSchedule $schedule): void
    {
        $windowEnd = now();
        $alert = $this->deliverableAlert($windowEnd);

        if ($alert === null) {
            return;
        }

        $snapshotFingerprint = $this->deliveryFingerprint($alert);
        $jobs = $matcher->matchingJobs($alert, $windowEnd);
        $alert = $this->deliverableAlert($windowEnd);

        if ($alert === null || $this->deliveryFingerprint($alert) !== $snapshotFingerprint) {
            return;
        }

        if ($jobs->isEmpty()) {
            $this->advanceWithoutNotification($alert, $snapshotFingerprint, $windowEnd, $schedule);

            return;
        }

        $payload = $jobs->map(fn (Job $job): array => [
            'id' => $job->id,
            'slug' => $job->slug,
            'title' => $job->title,
            'company' => $job->company->name,
            'location' => $job->location->name,
            'url' => '/jobs/'.$job->slug,
        ])->values()->all();

        $alert->user->notifyNow(
            new JobAlertMatchesNotification($alert, $payload),
            ['mail', 'database'],
        );

        $this->recordSuccessfulDelivery(
            $alert,
            $snapshotFingerprint,
            $jobs->pluck('id'),
            $windowEnd,
            $schedule,
        );
    }

    public function failed(?Throwable $exception): void
    {
        $failedAt = now();

        DB::transaction(function () use ($failedAt): void {
            $alert = JobAlert::query()->lockForUpdate()->find($this->alertId);

            if ($alert === null || ! $alert->is_active || $alert->next_run_at->isAfter($failedAt)) {
                return;
            }

            $alert->forceFill([
                'next_run_at' => app(JobAlertSchedule::class)->nextRun($alert->frequency, $failedAt),
            ])->save();
        });
    }

    private function deliverableAlert(Carbon $now): ?JobAlert
    {
        $alert = JobAlert::query()->with('user')->find($this->alertId);

        if ($alert === null
            || ! $alert->is_active
            || $alert->next_run_at->isAfter($now)
            || ! $alert->user->hasVerifiedEmail()) {
            return null;
        }

        return $alert;
    }

    private function advanceWithoutNotification(
        JobAlert $snapshot,
        string $snapshotFingerprint,
        Carbon $windowEnd,
        JobAlertSchedule $schedule,
    ): void {
        DB::transaction(function () use ($snapshot, $snapshotFingerprint, $windowEnd, $schedule): void {
            $alert = JobAlert::query()->lockForUpdate()->find($snapshot->id);

            if ($alert === null
                || ! $alert->is_active
                || $alert->next_run_at->isAfter($windowEnd)
                || $this->deliveryFingerprint($alert) !== $snapshotFingerprint) {
                return;
            }

            $alert->forceFill([
                'last_checked_at' => $windowEnd,
                'next_run_at' => $schedule->nextRun($alert->frequency, $windowEnd),
                'last_match_count' => 0,
            ])->save();
        });
    }

    /** @param Collection<int, int> $jobIds */
    private function recordSuccessfulDelivery(
        JobAlert $snapshot,
        string $snapshotFingerprint,
        Collection $jobIds,
        Carbon $windowEnd,
        JobAlertSchedule $schedule,
    ): void {
        DB::transaction(function () use ($snapshot, $snapshotFingerprint, $jobIds, $windowEnd, $schedule): void {
            $alert = JobAlert::query()->lockForUpdate()->find($snapshot->id);

            if ($alert === null) {
                return;
            }

            $now = now();
            JobAlertMatch::query()->insertOrIgnore(
                $jobIds->map(fn (int $jobId): array => [
                    'job_alert_id' => $alert->id,
                    'job_id' => $jobId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all(),
            );

            $unchanged = $this->deliveryFingerprint($alert) === $snapshotFingerprint;
            $attributes = [
                'last_sent_at' => $windowEnd,
                'last_match_count' => $jobIds->count(),
            ];

            if ($unchanged) {
                $attributes['last_checked_at'] = $windowEnd;
                $attributes['next_run_at'] = $schedule->nextRun($alert->frequency, $windowEnd);
            }

            $alert->forceFill($attributes)->save();
        });
    }

    private function deliveryFingerprint(JobAlert $alert): string
    {
        $values = [];

        foreach ([
            'user_id',
            'name',
            'keywords',
            'job_type',
            'workplace',
            'category_id',
            'location_id',
            'frequency',
            'is_active',
            'last_checked_at',
            'next_run_at',
        ] as $field) {
            $values[$field] = $alert->getRawOriginal($field);
        }

        return hash('sha256', serialize($values));
    }
}
