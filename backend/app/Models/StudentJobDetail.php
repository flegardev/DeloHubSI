<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $start_date
 * @property Carbon|null $end_date
 */
#[Fillable([
    'job_id',
    'gross_hourly_rate',
    'estimated_net_hourly_rate',
    'weekly_hours',
    'schedule',
    'student_status_required',
    'minimum_age',
    'start_date',
    'end_date',
    'work_type',
    'referral_required',
    'paid_training',
])]
class StudentJobDetail extends Model
{
    protected $primaryKey = 'job_id';

    public $incrementing = false;

    protected function casts(): array
    {
        return [
            'gross_hourly_rate' => 'decimal:2',
            'estimated_net_hourly_rate' => 'decimal:2',
            'weekly_hours' => 'integer',
            'student_status_required' => 'boolean',
            'minimum_age' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'referral_required' => 'boolean',
            'paid_training' => 'boolean',
        ];
    }

    /** @return BelongsTo<Job, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }
}
