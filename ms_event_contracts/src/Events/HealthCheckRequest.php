<?php

namespace Acme\EventContracts\Events;

class HealthCheckRequest extends AbstractEvent
{
    public const EVENT_TYPE = 'infra.healthcheck.request';

    public function __construct(
        string $eventId,
        string $correlationId,
        string $source,
        string $target,
        string $occurredAt
    ) {
        parent::__construct(
            eventId: $eventId,
            eventType: self::EVENT_TYPE,
            correlationId: $correlationId,
            source: $source,
            target: $target,
            occurredAt: $occurredAt,
            payload: []
        );
    }
}
