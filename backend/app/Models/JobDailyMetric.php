<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** @property Carbon $metric_date */
#[Fillable(['job_id', 'metric_date', 'views', 'applications'])]
class JobDailyMetric extends Model
{
    protected function casts(): array
    {
        return [
            'metric_date' => 'date',
            'views' => 'integer',
            'applications' => 'integer',
        ];
    }

    /** @return BelongsTo<Job, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }
}
