<?php

namespace App\Application\Handlers;

use Acme\EventContracts\Events\PedidoCriado;
use App\Models\Shipment;
use Illuminate\Support\Str;
use InvalidArgumentException;

class OrderCreatedHandler
{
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
        ) {
            throw new InvalidArgumentException('Order event contains an invalid payload.');
        }

        Shipment::create([
            'id' => (string) Str::uuid(),
            'event_id' => $event['event_id'],
            'order_id' => $payload['pedido_id'],
            'status' => 'awaiting_dispatch',
        ]);
    }
}
