<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CompanyVerificationStatus;
use App\Enums\JobModerationStatus;
use App\Enums\JobStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ApproveModerationRequest;
use App\Http\Requests\Api\V1\RejectModerationRequest;
use App\Http\Resources\Api\V1\AdminCompanyResource;
use App\Models\Company;
use App\Models\CompanyVerification;
use App\Models\Job;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminCompanyModerationController extends Controller
{
    private const RELATIONS = ['latestVerification.reviewer', 'memberships.user'];

    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::enum(CompanyVerificationStatus::class)],
            'search' => ['nullable', 'string', 'max:160'],
        ]);

        $query = Company::query()->with(self::RELATIONS);

        if (isset($validated['status'])) {
            $query->where('verification_status', $validated['status']);
        }

        if (isset($validated['search']) && trim((string) $validated['search']) !== '') {
            $search = trim((string) $validated['search']);
            $query->where(function (Builder $builder) use ($search): void {
                $builder
                    ->whereLike('name', "%{$search}%", caseSensitive: false)
                    ->orWhereLike('registration_number', "%{$search}%", caseSensitive: false);
            });
        }

        return AdminCompanyResource::collection(
            $query
                ->orderByRaw("CASE WHEN verification_status = 'pending' THEN 0 WHEN verification_status = 'rejected' THEN 1 ELSE 2 END")
                ->latest()
                ->paginate(20)
                ->withQueryString(),
        );
    }

    public function show(Company $company): AdminCompanyResource
    {
        return new AdminCompanyResource($company->load(self::RELATIONS));
    }

    public function approve(
        ApproveModerationRequest $request,
        Company $company,
    ): AdminCompanyResource {
        $admin = $this->user($request);
        $validated = $request->validated();

        DB::transaction(function () use ($company, $admin, $validated): void {
            $locked = Company::query()->lockForUpdate()->findOrFail($company->id);

            if ($locked->verification_status !== CompanyVerificationStatus::Pending) {
                throw ValidationException::withMessages([
                    'status' => ['Only a pending company can be approved.'],
                ]);
            }

            if ($locked->registration_number === null || trim($locked->registration_number) === '') {
                throw ValidationException::withMessages([
                    'registration_number' => ['A registration number is required before approval.'],
                ]);
            }

            $verification = $this->pendingVerification($locked);
            $reviewedAt = now();
            $verification->forceFill([
                'status' => CompanyVerificationStatus::Verified,
                'reviewed_by' => $admin->id,
                'review_note' => $validated['note'] ?? null,
                'reviewed_at' => $reviewedAt,
            ])->save();
            $locked->forceFill([
                'verification_status' => CompanyVerificationStatus::Verified,
                'verified_at' => $reviewedAt,
            ])->save();
            $locked->jobs()
                ->where('status', JobStatus::Published->value)
                ->where('moderation_status', JobModerationStatus::Approved->value)
                ->whereNotNull('published_at')
                ->where(function (Builder $jobs): void {
                    $jobs->whereNull('expires_at')->orWhereDate('expires_at', '>=', today());
                })
                ->get()
                ->each(function (Job $job) use ($reviewedAt): void {
                    $job->forceFill([
                        'publicly_available_at' => $job->published_at?->isFuture() === true
                            ? $job->published_at
                            : $reviewedAt,
                    ])->save();
                });

            $this->auditLogger->record(
                $admin,
                'company.verification.approved',
                $locked,
                ['from' => 'pending', 'to' => 'verified'],
            );
        });

        return new AdminCompanyResource($company->refresh()->load(self::RELATIONS));
    }

    public function reject(
        RejectModerationRequest $request,
        Company $company,
    ): AdminCompanyResource {
        $admin = $this->user($request);
        $validated = $request->validated();

        DB::transaction(function () use ($company, $admin, $validated): void {
            $locked = Company::query()->lockForUpdate()->findOrFail($company->id);

            if ($locked->verification_status !== CompanyVerificationStatus::Pending) {
                throw ValidationException::withMessages([
                    'status' => ['Only a pending company can be rejected.'],
                ]);
            }

            $verification = $this->pendingVerification($locked);
            $reviewedAt = now();
            $verification->forceFill([
                'status' => CompanyVerificationStatus::Rejected,
                'reviewed_by' => $admin->id,
                'review_note' => $validated['reason'],
                'reviewed_at' => $reviewedAt,
            ])->save();
            $locked->forceFill([
                'verification_status' => CompanyVerificationStatus::Rejected,
                'verified_at' => null,
            ])->save();

            $this->auditLogger->record(
                $admin,
                'company.verification.rejected',
                $locked,
                ['from' => 'pending', 'to' => 'rejected'],
            );
        });

        return new AdminCompanyResource($company->refresh()->load(self::RELATIONS));
    }

    private function pendingVerification(Company $company): CompanyVerification
    {
        $verification = $company->verifications()
            ->where('status', CompanyVerificationStatus::Pending->value)
            ->latest('id')
            ->lockForUpdate()
            ->first();

        if ($verification !== null) {
            return $verification;
        }

        return $company->verifications()->create([
            'submitted_by' => null,
            'status' => CompanyVerificationStatus::Pending,
            'submitted_at' => now(),
        ]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'Unauthenticated.');

        return $user;
    }
}
