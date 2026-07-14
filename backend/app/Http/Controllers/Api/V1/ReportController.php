<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ReportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReviewReportRequest;
use App\Http\Requests\Api\V1\StoreReportRequest;
use App\Http\Resources\Api\V1\ReportResource;
use App\Models\AbuseReport;
use App\Models\Company;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReportController extends Controller
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function store(StoreReportRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $validated = $request->validated();
        $targetType = (string) $validated['target_type'];
        $targetId = (int) $validated['target_id'];
        $this->authorizeTarget($user, $targetType, $targetId);
        $activeKey = implode(':', [$user->id, $targetType, $targetId, $validated['category']]);

        $report = DB::transaction(function () use ($user, $validated, $targetType, $targetId, $activeKey): AbuseReport {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if (AbuseReport::query()->where('active_key', $activeKey)->exists()) {
                throw ValidationException::withMessages([
                    'report' => ['You already have an active report for this target and category.'],
                ]);
            }

            return AbuseReport::query()->create([
                'reference' => (string) Str::uuid(),
                'reporter_id' => $user->id,
                'target_type' => $targetType,
                'target_id' => $targetId,
                'category' => $validated['category'],
                'details' => $validated['details'],
                'status' => ReportStatus::Open,
                'active_key' => $activeKey,
            ]);
        });

        return (new ReportResource($report))->response()->setStatusCode(201);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::enum(ReportStatus::class)],
            'target_type' => ['nullable', Rule::in(['job', 'company', 'application'])],
        ]);
        $query = AbuseReport::query()->with(['reporter', 'resolver'])->latest();

        if (isset($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (isset($validated['target_type'])) {
            $query->where('target_type', $validated['target_type']);
        }

        return ReportResource::collection($query->paginate(30)->withQueryString());
    }

    public function update(ReviewReportRequest $request, AbuseReport $report): ReportResource
    {
        $admin = $this->user($request);
        $nextStatus = ReportStatus::from((string) $request->validated('status'));

        DB::transaction(function () use ($report, $admin, $nextStatus, $request): void {
            $locked = AbuseReport::query()->lockForUpdate()->findOrFail($report->id);

            if ($locked->status->isClosed()) {
                throw ValidationException::withMessages([
                    'status' => ['A closed report cannot be changed.'],
                ]);
            }

            $locked->forceFill([
                'status' => $nextStatus,
                'active_key' => $nextStatus->isClosed() ? null : $locked->active_key,
                'resolved_by' => $admin->id,
                'resolution_note' => $request->validated('resolution_note'),
                'resolved_at' => $nextStatus->isClosed() ? now() : null,
            ])->save();
            $this->auditLogger->record(
                $admin,
                'report.status_changed',
                $locked,
                ['to' => $nextStatus->value, 'reference' => $locked->reference],
            );
        });

        return new ReportResource($report->refresh()->load(['reporter', 'resolver']));
    }

    private function authorizeTarget(User $user, string $targetType, int $targetId): void
    {
        if ($targetType === 'application') {
            $application = JobApplication::query()->findOrFail($targetId);
            Gate::forUser($user)->authorize('viewMessages', $application);

            return;
        }

        if ($targetType === 'job') {
            Job::query()->publiclyVisible()->findOrFail($targetId);

            return;
        }

        Company::query()->findOrFail($targetId);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'Unauthenticated.');

        return $user;
    }
}
