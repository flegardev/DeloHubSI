<?php

namespace App\Models;

use App\Enums\CompanyVerificationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property CompanyVerificationStatus $verification_status
 * @property Carbon|null $verified_at
 */
#[Fillable(['name', 'slug', 'registration_number', 'description', 'website_url', 'logo_url', 'verification_status', 'verified_at'])]
class Company extends Model
{
    protected function casts(): array
    {
        return [
            'verification_status' => CompanyVerificationStatus::class,
            'verified_at' => 'datetime',
        ];
    }

    public function isVerified(): bool
    {
        return $this->verification_status === CompanyVerificationStatus::Verified;
    }

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_members')
            ->withPivot('role')
            ->withTimestamps();
    }

    /** @return HasMany<CompanyMember, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(CompanyMember::class);
    }

    /** @return HasMany<CompanyInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(CompanyInvitation::class);
    }

    /** @return HasMany<Job, $this> */
    public function jobs(): HasMany
    {
        return $this->hasMany(Job::class);
    }

    /** @return HasMany<CompanyVerification, $this> */
    public function verifications(): HasMany
    {
        return $this->hasMany(CompanyVerification::class);
    }

    /** @return HasOne<CompanyVerification, $this> */
    public function latestVerification(): HasOne
    {
        return $this->hasOne(CompanyVerification::class)->latestOfMany();
    }
}
