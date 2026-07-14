<?php

namespace App\Services\DomainEvents;

use App\Contracts\AmqpPublisherClient;
use App\Contracts\DomainEventPublisher;
use App\Models\DomainOutboxEvent;

final class RabbitMqDomainEventPublisher implements DomainEventPublisher
{
    public function __construct(private readonly AmqpPublisherClient $client) {}

    public function publish(DomainOutboxEvent $event): void
    {
        $body = json_encode([
            'id' => $event->id,
            'type' => $event->event_type,
            'aggregate' => [
                'type' => $event->aggregate_type,
                'id' => $event->aggregate_id,
            ],
            'occurred_at' => $event->occurred_at->toIso8601String(),
            'payload' => $event->payload,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $this->client->publishConfirmed(
            (string) config('rabbitmq.exchange'),
            $event->event_type,
            $body,
            [
                'content_type' => 'application/json',
                'content_encoding' => 'utf-8',
                'delivery_mode' => 2,
                'message_id' => $event->id,
                'type' => $event->event_type,
                'timestamp' => $event->occurred_at->getTimestamp(),
                'app_id' => (string) config('app.name'),
            ],
        );
    }
}
