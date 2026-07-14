<?php

namespace App\Contracts;

interface AmqpPublisherClient
{
    /** @param array<string, bool|int|string> $properties */
    public function publishConfirmed(
        string $exchange,
        string $routingKey,
        string $body,
        array $properties,
    ): void;
}
