<?php

namespace App\Application\Handlers;

use Acme\EventContracts\Events\PedidoCriado;
use App\Infrastructure\Messaging\OrderStatusEventRecorder;
use App\Models\Shipment;
use Illuminate\Support\Str;
use InvalidArgumentException;

class OrderCreatedHandler
{
    public function __construct(private OrderStatusEventRecorder $statusEvents) {}

    public function handle(array $event): void
    {
        $payload = $event['payload'] ?? null;

        if (
            ($event['event_type'] ?? null) !== PedidoCriado::EVENT_TYPE
            || !is_string($event['event_id'] ?? null)
            || !is_array($payload)
            || !is_string($payload['pedido_id'] ?? null)
            || !is_string($payload['cliente_id'] ?? null)
            || !is_array($payload['itens'] ?? null)
            || (isset($payload['pedido_referencia']) && !is_string($payload['pedido_referencia']))
        ) {
            throw new InvalidArgumentException('Order event contains an invalid payload.');
        }

        $existingShipment = Shipment::query()->where('order_id', $payload['pedido_id'])->first();
        if ($existingShipment?->status === 'cancelled') {
            $this->statusEvents->record(
                $payload['pedido_id'],
                $event['event_id'],
                $event['correlation_id'] ?? $event['event_id'],
                'cancelled',
                'cancelled',
                'Pedido já cancelado; nenhum envio foi criado.'
            );

            return;
        }

        Shipment::create([
            'id' => (string) Str::uuid(),
            'event_id' => $event['event_id'],
            'order_id' => $payload['pedido_id'],
            'reference' => $payload['pedido_referencia'] ?? null,
            'status' => 'awaiting_dispatch',
        ]);

        $this->statusEvents->record(
            $payload['pedido_id'],
            $event['event_id'],
            $event['correlation_id'] ?? $event['event_id'],
            'completed',
            'awaiting_dispatch',
            'Envio registrado e pronto para despacho.'
        );
    }
}
