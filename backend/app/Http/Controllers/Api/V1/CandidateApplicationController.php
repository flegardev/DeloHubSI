<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ApplicationStatus;
use App\Enums\JobType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreApplicationRequest;
use App\Http\Requests\Api\V1\WithdrawApplicationRequest;
use App\Http\Resources\Api\V1\CandidateApplicationResource;
use App\Models\CandidateProfile;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CandidateApplicationController extends Controller
{
    private const SUMMARY_RELATIONS = [
        'job.company',
        'job.category',
        'job.location',
        'job.skills',
        'job.studentDetails',
        'job.careerDetails',
        'resume',
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'job_id' => ['nullable', 'integer', 'exists:jobs,id'],
        ]);

        $query = JobApplication::query()
            ->with(self::SUMMARY_RELATIONS)
            ->whereHas('candidateProfile', fn ($candidate) => $candidate->where('user_id', $this->user($request)->id));

        if (isset($validated['job_id'])) {
            $query->where('job_id', $validated['job_id']);
        }

        return CandidateApplicationResource::collection(
            $query->latest('submitted_at')->paginate(20)->withQueryString(),
        );
    }

    public function show(JobApplication $application): CandidateApplicationResource
    {
        Gate::authorize('viewCandidate', $application);

        return new CandidateApplicationResource($application->load([
            ...self::SUMMARY_RELATIONS,
            'statusHistory.changedBy',
        ]));
    }

    public function store(StoreApplicationRequest $request, Job $job): JsonResponse
    {
        $user = $this->user($request);
        $profile = $this->candidateProfile($user);
        $validated = $request->validated();
        $resumeId = (int) $validated['resume_id'];

        $application = DB::transaction(function () use ($profile, $job, $resumeId, $validated, $user): JobApplication {
            $lockedJob = Job::query()
                ->with(['company', 'careerDetails'])
                ->lockForUpdate()
                ->findOrFail($job->id);
            $this->assertAcceptingApplications($lockedJob);
            CandidateProfile::query()->whereKey($profile->id)->lockForUpdate()->firstOrFail();
            $resume = $profile->resumes()->lockForUpdate()->findOrFail($resumeId);

            if (! $resume->isAvailable()) {
                throw ValidationException::withMessages([
                    'resume_id' => ['This resume is not available until its malware scan passes.'],
                ]);
            }

            if ($profile->applications()->where('job_id', $lockedJob->id)->exists()) {
                throw ValidationException::withMessages([
                    'job' => ['You have already applied for this job.'],
                ]);
            }

            $application = $profile->applications()->create([
                'job_id' => $lockedJob->id,
                'resume_id' => $resume->id,
                'status' => ApplicationStatus::Submitted,
                'cover_message' => $validated['cover_message'] ?? null,
                'submitted_at' => now(),
            ]);

            $application->statusHistory()->create([
                'changed_by' => $user->id,
                'from_status' => null,
                'to_status' => ApplicationStatus::Submitted,
            ]);

            return $application;
        });

        return (new CandidateApplicationResource($application->load([
            ...self::SUMMARY_RELATIONS,
            'statusHistory.changedBy',
        ])))->response()->setStatusCode(201);
    }

    public function withdraw(WithdrawApplicationRequest $request, JobApplication $application): CandidateApplicationResource
    {
        Gate::authorize('withdraw', $application);
        $validated = $request->validated();
        $user = $this->user($request);

        DB::transaction(function () use ($application, $validated, $user): void {
            $locked = JobApplication::query()->lockForUpdate()->findOrFail($application->id);

            if (! $locked->status->canBeWithdrawn()) {
                throw ValidationException::withMessages([
                    'status' => ['This application can no longer be withdrawn.'],
                ]);
            }

            $fromStatus = $locked->status;
            $locked->forceFill([
                'status' => ApplicationStatus::Withdrawn,
                'withdrawn_at' => now(),
            ])->save();
            $locked->statusHistory()->create([
                'changed_by' => $user->id,
                'from_status' => $fromStatus,
                'to_status' => ApplicationStatus::Withdrawn,
                'note' => $validated['note'] ?? null,
            ]);
        });

        return new CandidateApplicationResource($application->refresh()->load([
            ...self::SUMMARY_RELATIONS,
            'statusHistory.changedBy',
        ]));
    }

    private function assertAcceptingApplications(Job $job): void
    {
        $isPublic = Job::query()
            ->publiclyVisible()
            ->whereKey($job->getKey())
            ->exists();

        if ($isPublic && $job->type === JobType::Career) {
            $deadline = $job->careerDetails?->application_deadline;
            $isPublic = $deadline === null || $deadline->isToday() || $deadline->isFuture();
        }

        if (! $isPublic) {
            throw ValidationException::withMessages([
                'job' => ['This job is not accepting applications.'],
            ]);
        }
    }

    private function candidateProfile(User $user): CandidateProfile
    {
        $profile = $user->candidateProfile;

        if ($profile === null) {
            throw ValidationException::withMessages([
                'profile' => ['Create a candidate profile before applying.'],
            ]);
        }

        return $profile;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'Unauthenticated.');

        return $user;
    }
}
