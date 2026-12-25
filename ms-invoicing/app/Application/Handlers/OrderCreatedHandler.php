<?php

namespace App\Application\Handlers;

use Acme\EventContracts\Events\PedidoCriado;
use App\Models\Invoice;
use Illuminate\Support\Str;
use InvalidArgumentException;

class OrderCreatedHandler
{
    public function handle(array $event): void
    {
        if (($event['event_type'] ?? null) !== PedidoCriado::EVENT_TYPE) {
            throw new InvalidArgumentException('Expected a pedido.criado.v1 event.');
        }

        $payload = $event['payload'] ?? null;
        if (
            !is_array($payload)
            || !is_string($payload['pedido_id'] ?? null)
            || !is_string($payload['cliente_id'] ?? null)
            || !is_numeric($payload['valor_total'] ?? null)
            || !is_array($payload['itens'] ?? null)
        ) {
            throw new InvalidArgumentException('Order event contains an invalid payload.');
        }

        Invoice::create([
            'id' => (string) Str::uuid(),
            'event_id' => $event['event_id'],
            'order_id' => $payload['pedido_id'],
            'client_id' => $payload['cliente_id'],
            'total_amount' => number_format((float) $payload['valor_total'], 2, '.', ''),
            'items' => $payload['itens'],
            'status' => 'issued',
        ]);
    }
}
