<?php

namespace App\Models;

use App\Enums\PrivacyRequestStatus;
use App\Enums\PrivacyRequestType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property PrivacyRequestType $type
 * @property PrivacyRequestStatus $status
 * @property Carbon $requested_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $cancelled_at
 */
#[Fillable([
    'reference',
    'user_id',
    'type',
    'status',
    'active_key',
    'outcome_code',
    'requested_at',
    'completed_at',
    'cancelled_at',
])]
class PrivacyRequest extends Model
{
    protected function casts(): array
    {
        return [
            'type' => PrivacyRequestType::class,
            'status' => PrivacyRequestStatus::class,
            'requested_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
