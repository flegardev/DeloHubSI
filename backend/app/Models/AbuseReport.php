<?php

namespace App\Models;

use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property ReportCategory $category
 * @property ReportStatus $status
 * @property Carbon|null $resolved_at
 */
#[Fillable([
    'reference',
    'reporter_id',
    'target_type',
    'target_id',
    'category',
    'details',
    'status',
    'active_key',
    'resolved_by',
    'resolution_note',
    'resolved_at',
])]
class AbuseReport extends Model
{
    protected $table = 'reports';

    protected function casts(): array
    {
        return [
            'category' => ReportCategory::class,
            'status' => ReportStatus::class,
            'resolved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /** @return BelongsTo<User, $this> */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
