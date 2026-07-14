<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** @property Carbon|null $application_deadline */
#[Fillable([
    'job_id',
    'salary_min',
    'salary_max',
    'salary_basis',
    'salary_type',
    'employment_type',
    'contract_type',
    'seniority_level',
    'experience_years',
    'education_level',
    'visa_support',
    'benefits',
    'probation_months',
    'application_deadline',
])]
class CareerJobDetail extends Model
{
    protected $primaryKey = 'job_id';

    public $incrementing = false;

    protected function casts(): array
    {
        return [
            'salary_min' => 'decimal:2',
            'salary_max' => 'decimal:2',
            'experience_years' => 'integer',
            'visa_support' => 'boolean',
            'benefits' => 'array',
            'probation_months' => 'integer',
            'application_deadline' => 'date',
        ];
    }

    /** @return BelongsTo<Job, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }
}
