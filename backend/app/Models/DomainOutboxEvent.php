<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $event_type
 * @property string $aggregate_type
 * @property int $aggregate_id
 * @property array<string, mixed> $payload
 * @property Carbon $occurred_at
 * @property Carbon $available_at
 * @property Carbon|null $reserved_at
 * @property Carbon|null $published_at
 * @property int $attempts
 */
#[Fillable([
    'id',
    'event_type',
    'aggregate_type',
    'aggregate_id',
    'payload',
    'occurred_at',
    'available_at',
    'reserved_at',
    'published_at',
    'attempts',
    'last_error',
])]
class DomainOutboxEvent extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'aggregate_id' => 'integer',
            'payload' => 'array',
            'occurred_at' => 'datetime',
            'available_at' => 'datetime',
            'reserved_at' => 'datetime',
            'published_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }
}
