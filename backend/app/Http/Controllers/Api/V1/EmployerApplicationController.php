<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreApplicationNoteRequest;
use App\Http\Requests\Api\V1\UpdateApplicationStatusRequest;
use App\Http\Resources\Api\V1\ApplicationNoteResource;
use App\Http\Resources\Api\V1\EmployerApplicationResource;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use App\Notifications\ApplicationStatusChangedNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmployerApplicationController extends Controller
{
    private const SUMMARY_RELATIONS = [
        'job.company',
        'job.category',
        'job.location',
        'job.skills',
        'job.studentDetails',
        'job.careerDetails',
        'candidateProfile.user',
        'candidateProfile.location',
        'candidateProfile.studentProfile',
        'candidateProfile.careerProfile',
        'resume',
    ];

    public function jobApplications(Request $request, Job $job): AnonymousResourceCollection
    {
        Gate::authorize('view', $job);
        $validated = $request->validate([
            'status' => ['nullable', Rule::enum(ApplicationStatus::class)],
        ]);
        $query = $job->applications()->with(self::SUMMARY_RELATIONS);

        if (isset($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        return EmployerApplicationResource::collection(
            $query->latest('submitted_at')->paginate(20)->withQueryString(),
        );
    }

    public function show(JobApplication $application): EmployerApplicationResource
    {
        Gate::authorize('viewEmployer', $application);
        $application->load($this->detailRelations());
        Gate::authorize('download', $application->resume);

        return new EmployerApplicationResource($application, true);
    }

    public function updateStatus(
        UpdateApplicationStatusRequest $request,
        JobApplication $application,
    ): EmployerApplicationResource {
        Gate::authorize('updateStatus', $application);
        $validated = $request->validated();
        $nextStatus = ApplicationStatus::from((string) $validated['status']);
        $user = $this->user($request);

        DB::transaction(function () use ($application, $nextStatus, $validated, $user): void {
            $locked = JobApplication::query()->lockForUpdate()->findOrFail($application->id);

            if (! in_array($nextStatus, $locked->status->employerTransitions(), true)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot move an application from {$locked->status->value} to {$nextStatus->value}."],
                ]);
            }

            $fromStatus = $locked->status;
            $locked->forceFill(['status' => $nextStatus])->save();
            $locked->statusHistory()->create([
                'changed_by' => $user->id,
                'from_status' => $fromStatus,
                'to_status' => $nextStatus,
                'note' => $validated['note'] ?? null,
            ]);
        });

        $application->loadMissing(['candidateProfile.user', 'job']);
        $application->candidateProfile->user->notify(new ApplicationStatusChangedNotification(
            $application->id,
            $application->job->id,
            $application->job->title,
            $nextStatus,
        ));

        $application = $application->refresh()->load($this->detailRelations());
        Gate::authorize('download', $application->resume);

        return new EmployerApplicationResource($application, true);
    }

    public function notes(JobApplication $application): AnonymousResourceCollection
    {
        Gate::authorize('manageNotes', $application);

        return ApplicationNoteResource::collection(
            $application->notes()->with('author')->oldest()->get(),
        );
    }

    public function storeNote(
        StoreApplicationNoteRequest $request,
        JobApplication $application,
    ): JsonResponse {
        Gate::authorize('manageNotes', $application);
        $user = $this->user($request);

        $note = $application->notes()->create([
            'author_id' => $user->id,
            'body' => $request->validated('body'),
        ]);

        return (new ApplicationNoteResource($note->load('author')))->response()->setStatusCode(201);
    }

    /** @return list<string> */
    private function detailRelations(): array
    {
        return [
            ...self::SUMMARY_RELATIONS,
            'statusHistory.changedBy',
            'notes.author',
        ];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'Unauthenticated.');

        return $user;
    }
}
