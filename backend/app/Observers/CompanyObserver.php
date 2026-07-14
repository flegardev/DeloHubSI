<?php

namespace App\Observers;

use App\Jobs\SyncJobSearchDocument;
use App\Models\Company;
use App\Models\Job;
use App\Services\DomainEvents\DomainEventRecorder;

final class CompanyObserver
{
    public function __construct(private readonly DomainEventRecorder $events) {}

    public function updated(Company $company): void
    {
        if ($company->wasChanged('verification_status')) {
            $this->events->record('company.verification.changed', 'company', $company->id, [
                'company_id' => $company->id,
                'from_status' => $company->getPrevious()['verification_status'] ?? null,
                'to_status' => $company->verification_status->value,
            ]);
        }

        if (! $company->wasChanged(['verification_status', 'name', 'slug', 'logo_url'])) {
            return;
        }

        $company->jobs()->select('jobs.id')->eachById(
            fn (Job $job) => SyncJobSearchDocument::dispatch($job->id),
        );
    }
}
