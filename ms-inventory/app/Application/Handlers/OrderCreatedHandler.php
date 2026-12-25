<?php

namespace App\Application\Handlers;

use Acme\EventContracts\Events\PedidoCriado;
use App\Models\StockItem;
use InvalidArgumentException;
use RuntimeException;

class OrderCreatedHandler
{
    public function handle(array $event): void
    {
        $order = $this->orderPayload($event);

        foreach ($order['itens'] as $item) {
            if (
                !is_array($item)
                || !is_string($item['product_id'] ?? null)
                || !is_int($item['quantity'] ?? null)
                || $item['quantity'] < 1
            ) {
                throw new InvalidArgumentException('Order event contains an invalid item.');
            }

            $stock = StockItem::query()
                ->where('id_product', $item['product_id'])
                ->lockForUpdate()
                ->first();

            if ($stock === null) {
                throw new RuntimeException("No stock record for product {$item['product_id']}.");
            }

            $available = (float) $stock->quantity_available;
            if ($available < $item['quantity']) {
                throw new RuntimeException("Insufficient stock for product {$item['product_id']}.");
            }

            $stock->quantity_available = $available - $item['quantity'];
            $stock->quantity_reserved = (float) $stock->quantity_reserved + $item['quantity'];
            $stock->save();
        }
    }

    private function orderPayload(array $event): array
    {
        if (($event['event_type'] ?? null) !== PedidoCriado::EVENT_TYPE) {
            throw new InvalidArgumentException('Expected a pedido.criado.v1 event.');
        }

        $payload = $event['payload'] ?? null;
        if (
            !is_array($payload)
            || !is_string($payload['pedido_id'] ?? null)
            || !is_string($payload['cliente_id'] ?? null)
            || !is_array($payload['itens'] ?? null)
            || $payload['itens'] === []
        ) {
            throw new InvalidArgumentException('Order event contains an invalid payload.');
        }

        return $payload;
    }
}
