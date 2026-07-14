<?php

namespace App\Services\Search;

use App\Contracts\JobSearchIndex;
use App\Models\Job;

final class JobSearchProjector
{
    private const RELATIONS = [
        'company',
        'category',
        'location',
        'skills',
        'studentDetails',
        'careerDetails',
    ];

    public function __construct(private readonly JobSearchIndex $index) {}

    public function sync(int $jobId): void
    {
        if (! (bool) config('search.enabled', true)) {
            return;
        }

        $job = Job::query()->withTrashed()->with(self::RELATIONS)->find($jobId);

        if ($job === null || ! $job->isPubliclyVisible()) {
            $this->index->delete($jobId);

            return;
        }

        $student = $job->studentDetails;
        $career = $job->careerDetails;

        $this->index->upsert($job->id, [
            'id' => $job->id,
            'slug' => $job->slug,
            'title' => $job->title,
            'description' => $job->description,
            'type' => $job->type->value,
            'workplace' => $job->workplace->value,
            'featured' => $job->featured,
            'published_at' => $job->published_at?->toIso8601String(),
            'expires_at' => $job->expires_at?->toDateString(),
            'company_id' => $job->company->id,
            'company_name' => $job->company->name,
            'category_id' => $job->category->id,
            'category_name' => $job->category->name,
            'category_slug' => $job->category->slug,
            'location_id' => $job->location->id,
            'location_name' => $job->location->name,
            'location_slug' => $job->location->slug,
            'location_region' => $job->location->region,
            'skill_ids' => $job->skills->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all(),
            'skill_names' => $job->skills->pluck('name')->values()->all(),
            'skill_slugs' => $job->skills->pluck('slug')->values()->all(),
            'gross_hourly_rate' => $student?->gross_hourly_rate === null ? null : (float) $student->gross_hourly_rate,
            'weekly_hours' => $student?->weekly_hours,
            'salary_min' => $career?->salary_min === null ? null : (float) $career->salary_min,
            'salary_max' => $career?->salary_max === null ? null : (float) $career->salary_max,
            'salary_basis' => $career?->salary_basis,
            'employment_type' => $career?->employment_type,
            'contract_type' => $career?->contract_type,
            'seniority_level' => $career?->seniority_level,
        ]);
    }
}
