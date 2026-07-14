<?php

namespace App\Models;

use App\Enums\CompanyVerificationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property CompanyVerificationStatus $status
 * @property Carbon $submitted_at
 * @property Carbon|null $reviewed_at
 */
#[Fillable([
    'company_id',
    'submitted_by',
    'reviewed_by',
    'status',
    'submission_note',
    'review_note',
    'submitted_at',
    'reviewed_at',
])]
class CompanyVerification extends Model
{
    protected function casts(): array
    {
        return [
            'status' => CompanyVerificationStatus::class,
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
