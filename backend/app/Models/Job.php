<?php

namespace App\Models;

use App\Enums\CompanyVerificationStatus;
use App\Enums\JobModerationStatus;
use App\Enums\JobStatus;
use App\Enums\JobType;
use App\Enums\Workplace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property JobType $type
 * @property JobStatus $status
 * @property JobModerationStatus $moderation_status
 * @property Workplace $workplace
 * @property Carbon|null $published_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $expired_at
 * @property Carbon|null $moderated_at
 * @property Carbon|null $publicly_available_at
 */
#[Fillable([
    'company_id',
    'category_id',
    'location_id',
    'created_by',
    'type',
    'status',
    'workplace',
    'slug',
    'title',
    'description',
    'featured',
    'published_at',
    'expires_at',
    'expired_at',
    'moderation_status',
    'moderated_by',
    'moderated_at',
    'moderation_note',
    'publicly_available_at',
])]
class Job extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'type' => JobType::class,
            'status' => JobStatus::class,
            'moderation_status' => JobModerationStatus::class,
            'workplace' => Workplace::class,
            'featured' => 'boolean',
            'published_at' => 'datetime',
            'expires_at' => 'date',
            'expired_at' => 'datetime',
            'moderated_at' => 'datetime',
            'publicly_available_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<Job>  $query
     * @return Builder<Job>
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query
            ->where('status', JobStatus::Published->value)
            ->where('moderation_status', JobModerationStatus::Approved->value)
            ->whereHas('company', fn (Builder $company): Builder => $company
                ->where('verification_status', CompanyVerificationStatus::Verified->value))
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->whereNotNull('publicly_available_at')
            ->where('publicly_available_at', '<=', now())
            ->whereNull('expired_at')
            ->where(function (Builder $expirationQuery): void {
                $expirationQuery
                    ->whereNull('expires_at')
                    ->orWhereDate('expires_at', '>=', today());
            });
    }

    public function isPubliclyVisible(): bool
    {
        return ! $this->trashed()
            && $this->status === JobStatus::Published
            && $this->moderation_status === JobModerationStatus::Approved
            && $this->company->verification_status === CompanyVerificationStatus::Verified
            && $this->published_at !== null
            && ! $this->published_at->isFuture()
            && $this->publicly_available_at !== null
            && ! $this->publicly_available_at->isFuture()
            && $this->expired_at === null
            && ($this->expires_at === null || ! $this->expires_at->isBefore(today()));
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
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

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }

    /** @return BelongsToMany<Skill, $this> */
    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'job_skill');
    }

    /** @return HasOne<StudentJobDetail, $this> */
    public function studentDetails(): HasOne
    {
        return $this->hasOne(StudentJobDetail::class);
    }

    /** @return HasOne<CareerJobDetail, $this> */
    public function careerDetails(): HasOne
    {
        return $this->hasOne(CareerJobDetail::class);
    }

    /** @return HasMany<JobApplication, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    /** @return HasMany<SavedJob, $this> */
    public function savedJobs(): HasMany
    {
        return $this->hasMany(SavedJob::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function savedByUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'saved_jobs')->withTimestamps();
    }

    /** @return HasMany<JobAlertMatch, $this> */
    public function alertMatches(): HasMany
    {
        return $this->hasMany(JobAlertMatch::class);
    }

    /** @return HasMany<JobDailyMetric, $this> */
    public function dailyMetrics(): HasMany
    {
        return $this->hasMany(JobDailyMetric::class);
    }

    public function compensation(): ?string
    {
        if ($this->type === JobType::Student) {
            $details = $this->studentDetails;

            if ($details === null) {
                return null;
            }

            return number_format((float) $details->gross_hourly_rate, 2, ',', '.').' € / h';
        }

        $details = $this->careerDetails;

        if ($details?->salary_min === null) {
            return null;
        }

        $range = number_format((float) $details->salary_min, 0, ',', '.');

        if ($details->salary_max !== null) {
            $range .= '–'.number_format((float) $details->salary_max, 0, ',', '.');
        }

        $salaryType = $details->salary_type === 'net' ? 'neto' : 'bruto';
        $basis = $details->salary_basis === 'annual' ? 'leto' : 'mesec';

        return "{$range} € {$salaryType} / {$basis}";
    }
}
