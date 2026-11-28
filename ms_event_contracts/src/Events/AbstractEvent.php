<?php

namespace Acme\EventContracts\Events;

use Acme\EventContracts\Events\Contracts\EventInterface;

abstract class AbstractEvent implements EventInterface
{
    public function __construct(
        protected readonly string $eventId,
        protected readonly string $eventType,
        protected readonly string $correlationId,
        protected readonly string $source,
        protected readonly string $target,
        protected readonly string $occurredAt,
        protected readonly array $payload
    ) {}

    public function eventId(): string
    {
        return $this->eventId;
    }

    public function eventType(): string
    {
        return $this->eventType;
    }

    public function correlationId(): string
    {
        return $this->correlationId;
    }

    public function source(): string
    {
        return $this->source;
    }

    public function target(): string
    {
        return $this->target;
    }

    public function occurredAt(): string
    {
        return $this->occurredAt;
    }

    public function payload(): array
    {
        return $this->payload;
    }

    public function toArray(): array
    {
        return [
            'event_id'       => $this->eventId,
            'event_type'     => $this->eventType,
            'correlation_id' => $this->correlationId,
            'source'         => $this->source,
            'target'         => $this->target,
            'occurred_at'    => $this->occurredAt,
            'payload'        => $this->payload,
        ];
    }
}
