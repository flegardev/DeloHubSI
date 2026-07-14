<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\JobApplication;
use App\Models\User;

class JobApplicationPolicy
{
    public function before(User $user): ?bool
    {
        return $user->hasRole(RoleName::Admin) ? true : null;
    }

    public function viewCandidate(User $user, JobApplication $application): bool
    {
        return $this->belongsToCandidate($user, $application);
    }

    public function withdraw(User $user, JobApplication $application): bool
    {
        return $this->belongsToCandidate($user, $application);
    }

    public function viewEmployer(User $user, JobApplication $application): bool
    {
        return $this->belongsToEmployer($user, $application);
    }

    public function updateStatus(User $user, JobApplication $application): bool
    {
        return $this->belongsToEmployer($user, $application);
    }

    public function manageNotes(User $user, JobApplication $application): bool
    {
        return $this->belongsToEmployer($user, $application);
    }

    public function viewMessages(User $user, JobApplication $application): bool
    {
        return $this->belongsToCandidate($user, $application)
            || $this->belongsToEmployer($user, $application);
    }

    public function sendMessage(User $user, JobApplication $application): bool
    {
        return $application->status->canBeWithdrawn()
            && $this->viewMessages($user, $application);
    }

    private function belongsToCandidate(User $user, JobApplication $application): bool
    {
        return $application->candidateProfile()->where('user_id', $user->id)->exists();
    }

    private function belongsToEmployer(User $user, JobApplication $application): bool
    {
        return $application->job->company->members()->whereKey($user->id)->exists();
    }
}
