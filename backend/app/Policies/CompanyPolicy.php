<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Company;
use App\Models\User;

class CompanyPolicy
{
    public function before(User $user): ?bool
    {
        return $user->hasRole(RoleName::Admin) ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleName::Employer);
    }

    public function view(User $user, Company $company): bool
    {
        return $this->isMember($user, $company);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(RoleName::Employer);
    }

    public function update(User $user, Company $company): bool
    {
        return $this->isMember($user, $company);
    }

    public function createJob(User $user, Company $company): bool
    {
        return $this->isMember($user, $company);
    }

    public function viewTeam(User $user, Company $company): bool
    {
        return $this->isMember($user, $company);
    }

    public function manageTeam(User $user, Company $company): bool
    {
        return $company->memberships()
            ->where('user_id', $user->getKey())
            ->where('role', 'owner')
            ->exists();
    }

    private function isMember(User $user, Company $company): bool
    {
        return $company->members()->whereKey($user->getKey())->exists();
    }
}
