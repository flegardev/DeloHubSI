<?php

namespace App\Observers;

use App\Jobs\SyncJobSearchDocument;
use App\Models\Job;
use App\Services\DomainEvents\DomainEventRecorder;

final class JobObserver
{
    public function __construct(private readonly DomainEventRecorder $events) {}

    public function created(Job $job): void
    {
        $this->events->record('job.lifecycle.changed', 'job', $job->id, [
            'job_id' => $job->id,
            'company_id' => $job->company_id,
            'job_type' => $job->type->value,
            'from_status' => null,
            'to_status' => $job->status->value,
        ]);
        $this->queueProjection($job);
    }

    public function updated(Job $job): void
    {
        $previous = $job->getPrevious();

        if ($job->wasChanged('status')) {
            $this->events->record('job.lifecycle.changed', 'job', $job->id, [
                'job_id' => $job->id,
                'company_id' => $job->company_id,
                'job_type' => $job->type->value,
                'from_status' => $previous['status'] ?? null,
                'to_status' => $job->status->value,
            ]);
        }

        if ($job->wasChanged([
            'status',
            'moderation_status',
            'published_at',
            'publicly_available_at',
            'expires_at',
            'expired_at',
        ])) {
            $this->events->record('job.publication.changed', 'job', $job->id, [
                'job_id' => $job->id,
                'company_id' => $job->company_id,
                'lifecycle_status' => $job->status->value,
                'moderation_status' => $job->moderation_status->value,
                'is_public' => $job->isPubliclyVisible(),
            ]);
        }

        $this->queueProjection($job);
    }

    public function deleted(Job $job): void
    {
        $this->events->record('job.lifecycle.changed', 'job', $job->id, [
            'job_id' => $job->id,
            'company_id' => $job->company_id,
            'job_type' => $job->type->value,
            'from_status' => $job->status->value,
            'to_status' => 'deleted',
        ]);
        $this->queueProjection($job);
    }

    public function restored(Job $job): void
    {
        $this->events->record('job.lifecycle.changed', 'job', $job->id, [
            'job_id' => $job->id,
            'company_id' => $job->company_id,
            'job_type' => $job->type->value,
            'from_status' => 'deleted',
            'to_status' => $job->status->value,
        ]);
        $this->queueProjection($job);
    }

    private function queueProjection(Job $job): void
    {
        SyncJobSearchDocument::dispatch($job->id);
    }
}
