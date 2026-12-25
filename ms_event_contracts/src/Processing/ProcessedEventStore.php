<?php

namespace Acme\EventContracts\Processing;

interface ProcessedEventStore
{
    /**
     * Runs the handler once for this event identity, atomically with recording it.
     *
     * @param callable(): void $handler
     */
    public function processOnce(
        string $eventId,
        string $eventType,
        string $occurredAt,
        callable $handler
    ): bool;
}
