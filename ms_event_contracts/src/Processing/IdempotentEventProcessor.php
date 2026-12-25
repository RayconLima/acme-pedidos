<?php

namespace Acme\EventContracts\Processing;

use InvalidArgumentException;

final class IdempotentEventProcessor
{
    public function __construct(private ProcessedEventStore $store) {}

    /**
     * Returns true when processed and false when the event was already handled.
     */
    public function process(array $event, callable $handler): bool
    {
        $eventId = $event['event_id'] ?? null;
        $eventType = $event['event_type'] ?? null;
        $occurredAt = $event['occurred_at'] ?? null;

        if (!is_string($eventId) || $eventId === '') {
            throw new InvalidArgumentException('Event is missing a valid event_id.');
        }

        if (!is_string($eventType) || $eventType === '') {
            throw new InvalidArgumentException('Event is missing a valid event_type.');
        }

        if (!is_string($occurredAt) || $occurredAt === '') {
            throw new InvalidArgumentException('Event is missing a valid occurred_at.');
        }

        return $this->store->processOnce(
            $eventId,
            $eventType,
            $occurredAt,
            static fn () => $handler($event)
        );
    }
}
