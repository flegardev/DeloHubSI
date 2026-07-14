<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CompanyVerificationStatus;
use App\Enums\JobModerationStatus;
use App\Enums\JobStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ApproveModerationRequest;
use App\Http\Requests\Api\V1\RejectModerationRequest;
use App\Http\Resources\Api\V1\AdminJobResource;
use App\Models\Job;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\JobPublishability;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminJobModerationController extends Controller
{
    private const RELATIONS = [
        'company',
        'category',
        'location',
        'skills',
        'studentDetails',
        'careerDetails',
        'moderator',
    ];

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly JobPublishability $publishability,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::enum(JobModerationStatus::class)],
            'lifecycle_status' => ['nullable', Rule::enum(JobStatus::class)],
            'search' => ['nullable', 'string', 'max:160'],
        ]);

        $query = Job::query()
            ->with(self::RELATIONS)
            ->withCount('applications')
            ->where(function (Builder $builder): void {
                $builder
                    ->where('moderation_status', '!=', JobModerationStatus::Pending->value)
                    ->orWhere('status', JobStatus::Published->value);
            });

        if (isset($validated['status'])) {
            $query->where('moderation_status', $validated['status']);
        }

        if (isset($validated['lifecycle_status'])) {
            $query->where('status', $validated['lifecycle_status']);
        }

        if (isset($validated['search']) && trim((string) $validated['search']) !== '') {
            $search = trim((string) $validated['search']);
            $query->where(function (Builder $builder) use ($search): void {
                $builder
                    ->whereLike('title', "%{$search}%", caseSensitive: false)
                    ->orWhereHas('company', fn (Builder $company): Builder => $company
                        ->whereLike('name', "%{$search}%", caseSensitive: false));
            });
        }

        return AdminJobResource::collection(
            $query
                ->orderByRaw("CASE WHEN moderation_status = 'pending' THEN 0 WHEN moderation_status = 'rejected' THEN 1 ELSE 2 END")
                ->latest()
                ->paginate(20)
                ->withQueryString(),
        );
    }

    public function show(Job $job): AdminJobResource
    {
        return new AdminJobResource($job->load(self::RELATIONS)->loadCount('applications'));
    }

    public function approve(
        ApproveModerationRequest $request,
        Job $job,
    ): AdminJobResource {
        $admin = $this->user($request);
        $validated = $request->validated();

        DB::transaction(function () use ($job, $admin, $validated): void {
            $locked = Job::query()->with('company')->lockForUpdate()->findOrFail($job->id);

            if ($locked->moderation_status !== JobModerationStatus::Pending) {
                throw ValidationException::withMessages([
                    'status' => ['Only a pending job can be approved.'],
                ]);
            }

            if ($locked->status !== JobStatus::Published) {
                throw ValidationException::withMessages([
                    'status' => ['The employer must submit the job before approval.'],
                ]);
            }

            if ($locked->company->verification_status !== CompanyVerificationStatus::Verified) {
                throw ValidationException::withMessages([
                    'company' => ['The company must be verified before approving its job.'],
                ]);
            }

            $this->publishability->assert($locked);

            $locked->forceFill([
                'moderation_status' => JobModerationStatus::Approved,
                'moderated_by' => $admin->id,
                'moderated_at' => now(),
                'moderation_note' => $validated['note'] ?? null,
                'publicly_available_at' => $locked->published_at?->isFuture() === true
                    ? $locked->published_at
                    : now(),
            ])->save();

            $this->auditLogger->record(
                $admin,
                'job.moderation.approved',
                $locked,
                ['from' => 'pending', 'to' => 'approved'],
            );
        });

        return new AdminJobResource($job->refresh()->load(self::RELATIONS)->loadCount('applications'));
    }

    public function reject(
        RejectModerationRequest $request,
        Job $job,
    ): AdminJobResource {
        $admin = $this->user($request);
        $validated = $request->validated();

        DB::transaction(function () use ($job, $admin, $validated): void {
            $locked = Job::query()->lockForUpdate()->findOrFail($job->id);

            if (! in_array($locked->moderation_status, [
                JobModerationStatus::Pending,
                JobModerationStatus::Approved,
            ], true)) {
                throw ValidationException::withMessages([
                    'status' => ['Only a pending or approved job can be rejected.'],
                ]);
            }

            $from = $locked->moderation_status;
            $locked->forceFill([
                'status' => JobStatus::Paused,
                'moderation_status' => JobModerationStatus::Rejected,
                'moderated_by' => $admin->id,
                'moderated_at' => now(),
                'moderation_note' => $validated['reason'],
                'publicly_available_at' => null,
            ])->save();

            $this->auditLogger->record(
                $admin,
                'job.moderation.rejected',
                $locked,
                ['from' => $from->value, 'to' => 'rejected'],
            );
        });

        return new AdminJobResource($job->refresh()->load(self::RELATIONS)->loadCount('applications'));
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'Unauthenticated.');

        return $user;
    }
}
