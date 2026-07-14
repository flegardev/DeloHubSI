<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CompanyVerificationStatus;
use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreCompanyRequest;
use App\Http\Requests\Api\V1\SubmitCompanyVerificationRequest;
use App\Http\Resources\Api\V1\CompanyResource;
use App\Models\Company;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EmployerCompanyController extends Controller
{
    private const RELATIONS = ['latestVerification.reviewer'];

    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $this->user($request);
        Gate::authorize('viewAny', Company::class);

        $query = Company::query()->with(self::RELATIONS)->orderBy('name');

        if (! $user->hasRole(RoleName::Admin)) {
            $query
                ->whereHas('members', fn ($members) => $members->whereKey($user->id))
                ->with([
                    'memberships' => fn ($memberships) => $memberships->where('user_id', $user->id),
                ]);
        }

        return CompanyResource::collection($query->get());
    }

    public function store(StoreCompanyRequest $request): JsonResponse
    {
        $user = $this->user($request);
        Gate::authorize('create', Company::class);
        $validated = $request->validated();

        $company = DB::transaction(function () use ($user, $validated): Company {
            $company = Company::query()->create([
                'name' => $validated['name'],
                'slug' => $this->uniqueSlug((string) $validated['name']),
                'registration_number' => $validated['registration_number'] ?? null,
                'description' => $validated['description'] ?? null,
                'website_url' => $validated['website'] ?? null,
                'logo_url' => $validated['logo_url'] ?? null,
                'verification_status' => CompanyVerificationStatus::Pending,
            ]);

            $company->members()->attach($user->id, ['role' => 'owner']);
            $company->verifications()->create([
                'submitted_by' => $user->id,
                'status' => CompanyVerificationStatus::Pending,
                'submitted_at' => now(),
            ]);
            $this->auditLogger->record(
                $user,
                'company.verification.submitted',
                $company,
                ['to' => 'pending'],
            );

            return $company;
        });

        return (new CompanyResource($this->loadForUser($company, $user)))
            ->response()
            ->setStatusCode(201);
    }

    public function submitVerification(
        SubmitCompanyVerificationRequest $request,
        Company $company,
    ): CompanyResource {
        $user = $this->user($request);
        $validated = $request->validated();

        DB::transaction(function () use ($company, $user, $validated): void {
            $locked = Company::query()->lockForUpdate()->findOrFail($company->id);

            if ($locked->verification_status !== CompanyVerificationStatus::Rejected) {
                throw ValidationException::withMessages([
                    'status' => ['Only a rejected company can be resubmitted.'],
                ]);
            }

            $locked->forceFill([
                'registration_number' => $validated['registration_number'],
                'verification_status' => CompanyVerificationStatus::Pending,
                'verified_at' => null,
            ])->save();
            $locked->verifications()->create([
                'submitted_by' => $user->id,
                'status' => CompanyVerificationStatus::Pending,
                'submission_note' => $validated['submission_note'] ?? null,
                'submitted_at' => now(),
            ]);
            $this->auditLogger->record(
                $user,
                'company.verification.resubmitted',
                $locked,
                ['from' => 'rejected', 'to' => 'pending'],
            );
        });

        return new CompanyResource($this->loadForUser($company->refresh(), $user));
    }

    private function loadForUser(Company $company, User $user): Company
    {
        $company->load(self::RELATIONS);

        if ($user->hasRole(RoleName::Employer)) {
            $company->load([
                'memberships' => fn ($memberships) => $memberships->where('user_id', $user->id),
            ]);
        }

        return $company;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'Unauthenticated.');

        return $user;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'company';
        $slug = $base;
        $suffix = 2;

        while (Company::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
