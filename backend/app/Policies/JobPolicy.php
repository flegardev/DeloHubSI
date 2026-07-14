<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Job;
use App\Models\User;

class JobPolicy
{
    public function before(User $user): ?bool
    {
        return $user->hasRole(RoleName::Admin) ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleName::Employer);
    }

    public function view(User $user, Job $job): bool
    {
        return $this->belongsToCompany($user, $job);
    }

    public function update(User $user, Job $job): bool
    {
        return $this->belongsToCompany($user, $job);
    }

    public function delete(User $user, Job $job): bool
    {
        return $this->belongsToCompany($user, $job);
    }

    public function changeStatus(User $user, Job $job): bool
    {
        return $this->belongsToCompany($user, $job);
    }

    private function belongsToCompany(User $user, Job $job): bool
    {
        return $job->company->members()->whereKey($user->getKey())->exists();
    }
}
