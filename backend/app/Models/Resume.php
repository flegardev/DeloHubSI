<?php

namespace App\Models;

use App\Enums\ResumeScanStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property ResumeScanStatus $scan_status
 * @property int $scan_attempts
 * @property Carbon|null $erased_at
 * @property Carbon|null $quarantined_at
 * @property Carbon|null $scanned_at
 */
#[Fillable([
    'candidate_profile_id',
    'display_name',
    'original_filename',
    'disk',
    'path',
    'mime_type',
    'size_bytes',
    'sha256',
    'is_default',
    'erased_at',
    'scan_status',
    'scan_attempts',
    'quarantined_at',
    'scanned_at',
    'scan_engine',
    'malware_signature',
    'scan_error',
])]
class Resume extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'is_default' => 'boolean',
            'erased_at' => 'datetime',
            'scan_status' => ResumeScanStatus::class,
            'scan_attempts' => 'integer',
            'quarantined_at' => 'datetime',
            'scanned_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<CandidateProfile, $this> */
    public function candidateProfile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class);
    }

    /** @return HasMany<JobApplication, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    public function isAvailable(): bool
    {
        return $this->erased_at === null && $this->scan_status === ResumeScanStatus::Clean;
    }
}
