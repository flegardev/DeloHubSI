<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property ApplicationStatus $status
 * @property Carbon $submitted_at
 * @property Carbon|null $withdrawn_at
 */
#[Fillable([
    'candidate_profile_id',
    'job_id',
    'resume_id',
    'status',
    'cover_message',
    'submitted_at',
    'withdrawn_at',
])]
class JobApplication extends Model
{
    protected $table = 'applications';

    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'submitted_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<CandidateProfile, $this> */
    public function candidateProfile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class);
    }

    /** @return BelongsTo<Job, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class)->withTrashed();
    }

    /** @return BelongsTo<Resume, $this> */
    public function resume(): BelongsTo
    {
        return $this->belongsTo(Resume::class);
    }

    /** @return HasMany<ApplicationStatusHistory, $this> */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(ApplicationStatusHistory::class, 'application_id')->oldest();
    }

    /** @return HasMany<ApplicationNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(ApplicationNote::class, 'application_id')->oldest();
    }

    /** @return HasMany<ApplicationMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(ApplicationMessage::class, 'application_id')->oldest();
    }
}
