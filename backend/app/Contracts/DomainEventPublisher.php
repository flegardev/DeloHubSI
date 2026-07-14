<?php

namespace App\Contracts;

use App\Models\DomainOutboxEvent;

interface DomainEventPublisher
{
    public function publish(DomainOutboxEvent $event): void;
}
