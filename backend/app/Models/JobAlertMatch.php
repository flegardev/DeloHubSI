<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['job_alert_id', 'job_id'])]
class JobAlertMatch extends Model
{
    /** @return BelongsTo<JobAlert, $this> */
    public function jobAlert(): BelongsTo
    {
        return $this->belongsTo(JobAlert::class);
    }

    /** @return BelongsTo<Job, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class)->withTrashed();
    }
}
