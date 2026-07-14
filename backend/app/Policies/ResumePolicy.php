<?php

namespace App\Policies;

use App\Models\Resume;
use App\Models\User;

class ResumePolicy
{
    public function delete(User $user, Resume $resume): bool
    {
        if ($resume->erased_at !== null) {
            return false;
        }

        return $resume->candidateProfile()->where('user_id', $user->id)->exists();
    }

    public function download(User $user, Resume $resume): bool
    {
        if (! $resume->isAvailable()) {
            return false;
        }

        if ($resume->candidateProfile()->where('user_id', $user->id)->exists()) {
            return true;
        }

        return $resume->applications()
            ->whereHas('job.company.members', fn ($members) => $members->whereKey($user->id))
            ->exists();
    }
}
