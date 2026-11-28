<?php

namespace Acme\EventContracts\Events;

class HealthCheckResponse extends AbstractEvent
{
    public const EVENT_TYPE = 'infra.healthcheck.response.v1';

    public function __construct(
        string $eventId,
        string $correlationId,
        string $source,
        string $target,
        string $occurredAt,
        string $status
    ) {
        parent::__construct(
            eventId: $eventId,
            eventType: self::EVENT_TYPE,
            correlationId: $correlationId,
            source: $source,
            target: $target,
            occurredAt: $occurredAt,
            payload: [
                'status' => $status
            ]
        );
    }
}
