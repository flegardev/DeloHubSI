<?php

namespace App\Services;

use App\Models\Job;
use App\Models\JobAlert;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

final class JobAlertMatcher
{
    private const MAX_MATCHES_PER_DELIVERY = 20;

    /** @return Collection<int, Job> */
    public function matchingJobs(JobAlert $alert, Carbon $windowEnd): Collection
    {
        $query = Job::query()
            ->publiclyVisible()
            ->with(['company', 'location'])
            ->where('publicly_available_at', '>=', $alert->created_at)
            ->where('publicly_available_at', '<=', $windowEnd)
            ->whereDoesntHave('alertMatches', fn (Builder $matches): Builder => $matches
                ->where('job_alert_id', $alert->id));

        if ($alert->keywords !== null && trim($alert->keywords) !== '') {
            $keywords = trim($alert->keywords);
            $query->where(function (Builder $jobs) use ($keywords): void {
                $jobs
                    ->whereLike('title', "%{$keywords}%", caseSensitive: false)
                    ->orWhereLike('description', "%{$keywords}%", caseSensitive: false)
                    ->orWhereHas('company', fn (Builder $companies): Builder => $companies
                        ->whereLike('name', "%{$keywords}%", caseSensitive: false))
                    ->orWhereHas('skills', fn (Builder $skills): Builder => $skills
                        ->whereLike('name', "%{$keywords}%", caseSensitive: false));
            });
        }

        if ($alert->job_type !== null) {
            $query->where('type', $alert->job_type->value);
        }

        if ($alert->workplace !== null) {
            $query->where('workplace', $alert->workplace->value);
        }

        if ($alert->category_id !== null) {
            $query->where('category_id', $alert->category_id);
        }

        if ($alert->location_id !== null) {
            $query->where('location_id', $alert->location_id);
        }

        return $query
            ->orderBy('publicly_available_at')
            ->orderBy('id')
            ->limit(self::MAX_MATCHES_PER_DELIVERY)
            ->get();
    }
}
