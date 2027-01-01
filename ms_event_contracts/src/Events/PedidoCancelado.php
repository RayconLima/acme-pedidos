<?php

namespace Acme\EventContracts\Events;

class PedidoCancelado extends AbstractEvent
{
    public const EVENT_TYPE = 'pedido.cancelado.v1';

    public function __construct(
        string $eventId,
        string $correlationId,
        string $source,
        string $target,
        string $occurredAt,
        string $pedidoId,
        string $clienteId,
        float $valorTotal,
        array $itens,
        string $motivo
    ) {
        parent::__construct(
            eventId: $eventId,
            eventType: self::EVENT_TYPE,
            correlationId: $correlationId,
            source: $source,
            target: $target,
            occurredAt: $occurredAt,
            payload: [
                'pedido_id' => $pedidoId,
                'cliente_id' => $clienteId,
                'valor_total' => $valorTotal,
                'itens' => $itens,
                'motivo' => $motivo,
            ]
        );
    }
}
