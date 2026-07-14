<?php

namespace App\Models;

use App\Enums\Workplace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property Workplace|null $desired_workplace
 */
#[Fillable(['candidate_profile_id', 'current_title', 'years_experience', 'education_level', 'desired_workplace'])]
class CareerProfile extends Model
{
    protected $primaryKey = 'candidate_profile_id';

    public $incrementing = false;

    protected function casts(): array
    {
        return [
            'years_experience' => 'integer',
            'desired_workplace' => Workplace::class,
        ];
    }

    /** @return BelongsTo<CandidateProfile, $this> */
    public function candidateProfile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class);
    }
}
