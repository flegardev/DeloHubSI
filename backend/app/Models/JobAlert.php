<?php

namespace App\Models;

use App\Enums\AlertFrequency;
use App\Enums\JobType;
use App\Enums\Workplace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property JobType|null $job_type
 * @property Workplace|null $workplace
 * @property AlertFrequency $frequency
 * @property bool $is_active
 * @property Carbon|null $last_checked_at
 * @property Carbon $next_run_at
 * @property Carbon|null $last_sent_at
 * @property int $last_match_count
 */
#[Fillable([
    'user_id',
    'name',
    'keywords',
    'job_type',
    'workplace',
    'category_id',
    'location_id',
    'frequency',
    'is_active',
    'last_checked_at',
    'next_run_at',
    'last_sent_at',
    'last_match_count',
])]
class JobAlert extends Model
{
    protected function casts(): array
    {
        return [
            'job_type' => JobType::class,
            'workplace' => Workplace::class,
            'frequency' => AlertFrequency::class,
            'is_active' => 'boolean',
            'last_checked_at' => 'datetime',
            'next_run_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'last_match_count' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** @return HasMany<JobAlertMatch, $this> */
    public function matches(): HasMany
    {
        return $this->hasMany(JobAlertMatch::class);
    }
}
