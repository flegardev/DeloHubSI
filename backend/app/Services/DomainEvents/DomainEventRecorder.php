<?php

namespace App\Services\DomainEvents;

use App\Models\DomainOutboxEvent;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class DomainEventRecorder
{
    /** @param array<string, mixed> $payload */
    public function record(
        string $eventType,
        string $aggregateType,
        int $aggregateId,
        array $payload,
    ): DomainOutboxEvent {
        $this->assertNonPiiPayload($payload);
        $now = now();

        return DomainOutboxEvent::query()->create([
            'id' => (string) Str::uuid(),
            'event_type' => $eventType,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'payload' => $payload,
            'occurred_at' => $now,
            'available_at' => $now,
        ]);
    }

    /** @param array<string, mixed> $payload */
    private function assertNonPiiPayload(array $payload): void
    {
        array_walk_recursive($payload, function (mixed $value, string|int $key): void {
            if (is_string($key) && preg_match(
                '/email|name|phone|address|message|note|description|token|password|filename|resume/i',
                $key,
            ) === 1) {
                throw new InvalidArgumentException("Domain event payload key [{$key}] may contain personal data.");
            }

            if (is_resource($value) || is_object($value)) {
                throw new InvalidArgumentException('Domain event payloads must contain JSON scalar values only.');
            }
        });
    }
}
