<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $student_status_valid_until
 */
#[Fillable(['candidate_profile_id', 'school_name', 'study_program', 'student_status_valid_until'])]
class StudentProfile extends Model
{
    protected $primaryKey = 'candidate_profile_id';

    public $incrementing = false;

    protected function casts(): array
    {
        return [
            'student_status_valid_until' => 'date',
        ];
    }

    /** @return BelongsTo<CandidateProfile, $this> */
    public function candidateProfile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class);
    }
}
