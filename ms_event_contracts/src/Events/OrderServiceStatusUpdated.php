<?php

namespace Acme\EventContracts\Events;

class OrderServiceStatusUpdated extends AbstractEvent
{
    public const EVENT_TYPE = 'pedido.servico.status.atualizado.v1';

    public function __construct(
        string $eventId,
        string $correlationId,
        string $source,
        string $occurredAt,
        string $orderId,
        string $service,
        string $state,
        string $status,
        string $message,
        string $originEventId
    ) {
        parent::__construct(
            eventId: $eventId,
            eventType: self::EVENT_TYPE,
            correlationId: $correlationId,
            source: $source,
            target: 'ms-orders',
            occurredAt: $occurredAt,
            payload: [
                'pedido_id' => $orderId,
                'service' => $service,
                'state' => $state,
                'status' => $status,
                'message' => $message,
                'origin_event_id' => $originEventId,
            ]
        );
    }
}
