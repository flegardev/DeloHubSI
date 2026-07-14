<?php

namespace App\Models;

use App\Enums\RoleName;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property string $locale
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $processing_restricted_at
 * @property Carbon|null $anonymized_at
 * @property Carbon|null $suspended_at
 */
#[Fillable(['name', 'email', 'password', 'role_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsToMany<Company, $this> */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_members')
            ->withPivot('role')
            ->withTimestamps();
    }

    /** @return HasMany<CompanyMember, $this> */
    public function companyMemberships(): HasMany
    {
        return $this->hasMany(CompanyMember::class);
    }

    /** @return HasMany<CompanyInvitation, $this> */
    public function sentCompanyInvitations(): HasMany
    {
        return $this->hasMany(CompanyInvitation::class, 'invited_by');
    }

    /** @return HasMany<CompanyInvitation, $this> */
    public function acceptedCompanyInvitations(): HasMany
    {
        return $this->hasMany(CompanyInvitation::class, 'accepted_by');
    }

    /** @return HasMany<PolicyAcceptance, $this> */
    public function policyAcceptances(): HasMany
    {
        return $this->hasMany(PolicyAcceptance::class);
    }

    /** @return HasMany<PrivacyRequest, $this> */
    public function privacyRequests(): HasMany
    {
        return $this->hasMany(PrivacyRequest::class);
    }

    /** @return HasMany<Job, $this> */
    public function createdJobs(): HasMany
    {
        return $this->hasMany(Job::class, 'created_by');
    }

    /** @return HasMany<SavedJob, $this> */
    public function savedJobs(): HasMany
    {
        return $this->hasMany(SavedJob::class);
    }

    /** @return BelongsToMany<Job, $this> */
    public function savedJobListings(): BelongsToMany
    {
        return $this->belongsToMany(Job::class, 'saved_jobs')->withTimestamps();
    }

    /** @return HasMany<JobAlert, $this> */
    public function jobAlerts(): HasMany
    {
        return $this->hasMany(JobAlert::class);
    }

    /** @return HasOne<CandidateProfile, $this> */
    public function candidateProfile(): HasOne
    {
        return $this->hasOne(CandidateProfile::class);
    }

    /** @return HasMany<ApplicationStatusHistory, $this> */
    public function applicationStatusChanges(): HasMany
    {
        return $this->hasMany(ApplicationStatusHistory::class, 'changed_by');
    }

    /** @return HasMany<ApplicationNote, $this> */
    public function applicationNotes(): HasMany
    {
        return $this->hasMany(ApplicationNote::class, 'author_id');
    }

    /** @return HasMany<ApplicationMessage, $this> */
    public function applicationMessages(): HasMany
    {
        return $this->hasMany(ApplicationMessage::class, 'sender_id');
    }

    /** @return HasMany<AbuseReport, $this> */
    public function submittedReports(): HasMany
    {
        return $this->hasMany(AbuseReport::class, 'reporter_id');
    }

    /** @return HasMany<CompanyVerification, $this> */
    public function submittedCompanyVerifications(): HasMany
    {
        return $this->hasMany(CompanyVerification::class, 'submitted_by');
    }

    /** @return HasMany<CompanyVerification, $this> */
    public function reviewedCompanyVerifications(): HasMany
    {
        return $this->hasMany(CompanyVerification::class, 'reviewed_by');
    }

    /** @return HasMany<AuditLog, $this> */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'actor_id');
    }

    public function hasRole(RoleName|string ...$roles): bool
    {
        $currentRole = $this->role?->name;

        if ($currentRole === null) {
            return false;
        }

        return collect($roles)->contains(
            fn (RoleName|string $role): bool => ($role instanceof RoleName ? $role->value : $role) === $currentRole->value,
        );
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'processing_restricted_at' => 'datetime',
            'anonymized_at' => 'datetime',
            'suspended_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
