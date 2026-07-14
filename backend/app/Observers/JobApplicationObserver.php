<?php

namespace App\Observers;

use App\Models\JobApplication;
use App\Services\DomainEvents\DomainEventRecorder;

final class JobApplicationObserver
{
    public function __construct(private readonly DomainEventRecorder $events) {}

    public function created(JobApplication $application): void
    {
        $this->events->record('application.submitted', 'application', $application->id, [
            'application_id' => $application->id,
            'job_id' => $application->job_id,
            'candidate_profile_id' => $application->candidate_profile_id,
            'status' => $application->status->value,
        ]);
    }

    public function updated(JobApplication $application): void
    {
        if (! $application->wasChanged('status')) {
            return;
        }

        $this->events->record('application.status.changed', 'application', $application->id, [
            'application_id' => $application->id,
            'job_id' => $application->job_id,
            'from_status' => $application->getPrevious()['status'] ?? null,
            'to_status' => $application->status->value,
        ]);
    }
}
