<?php

namespace App\Application\Handlers;

use Acme\EventContracts\Events\PedidoCriado;
use App\Infrastructure\Messaging\OrderStatusEventRecorder;
use App\Models\OrderReservation;
use App\Models\StockItem;
use InvalidArgumentException;
use Illuminate\Support\Str;

class OrderCreatedHandler
{
    public function __construct(private OrderStatusEventRecorder $statusEvents) {}

    public function handle(array $event): void
    {
        $order = $this->orderPayload($event);
        $existingReservation = OrderReservation::query()->where('order_id', $order['pedido_id'])->first();

        if ($existingReservation?->status === 'cancelled') {
            $this->statusEvents->record(
                $order['pedido_id'],
                $event['event_id'],
                $event['correlation_id'] ?? $event['event_id'],
                'cancelled',
                'cancelled',
                'Pedido já cancelado; nenhuma reserva foi criada.'
            );

            return;
        }

        if ($existingReservation?->status === 'compensation_failed') {
            $this->statusEvents->record(
                $order['pedido_id'],
                $event['event_id'],
                $event['correlation_id'] ?? $event['event_id'],
                'failed',
                'compensation_failed',
                $existingReservation->message ?? 'A compensação do estoque requer intervenção manual.'
            );

            return;
        }

        $quantities = [];

        foreach ($order['itens'] as $item) {
            if (
                !is_array($item)
                || !is_string($item['product_id'] ?? null)
                || !is_int($item['quantity'] ?? null)
                || $item['quantity'] < 1
            ) {
                throw new InvalidArgumentException('Order event contains an invalid item.');
            }

            $productId = $item['product_id'];
            $currentQuantity = $quantities[$productId] ?? 0;

            if ($item['quantity'] > PHP_INT_MAX - $currentQuantity) {
                throw new InvalidArgumentException('Order event contains an excessive product quantity.');
            }

            $quantities[$productId] = $currentQuantity + $item['quantity'];
        }

        $stocks = StockItem::query()
            ->whereIn('id_product', array_keys($quantities))
            ->orderBy('id_product')
            ->lockForUpdate()
            ->get()
            ->keyBy('id_product');

        foreach ($quantities as $productId => $quantity) {
            $stock = $stocks->get($productId);

            if ($stock === null) {
                $this->recordRejection($event, $order, "Produto {$productId} não cadastrado no estoque.");

                return;
            }

            if ((float) $stock->quantity_available < $quantity) {
                $this->recordRejection($event, $order, "Estoque insuficiente para o produto {$productId}.");

                return;
            }
        }

        foreach ($quantities as $productId => $quantity) {
            $stock = $stocks->get($productId);
            $stock->quantity_available = (float) $stock->quantity_available - $quantity;
            $stock->quantity_reserved = (float) $stock->quantity_reserved + $quantity;
            $stock->save();
        }

        OrderReservation::create([
            'id' => (string) Str::uuid(),
            'event_id' => $event['event_id'],
            'order_id' => $order['pedido_id'],
            'status' => 'reserved',
        ]);

        $this->statusEvents->record(
            $order['pedido_id'],
            $event['event_id'],
            $event['correlation_id'] ?? $event['event_id'],
            'completed',
            'reserved',
            'Estoque reservado para o pedido.'
        );
    }

    private function orderPayload(array $event): array
    {
        if (($event['event_type'] ?? null) !== PedidoCriado::EVENT_TYPE) {
            throw new InvalidArgumentException('Expected a pedido.criado.v1 event.');
        }

        $payload = $event['payload'] ?? null;
        if (
            !is_string($event['event_id'] ?? null)
            || !is_array($payload)
            || !is_string($payload['pedido_id'] ?? null)
            || !is_string($payload['cliente_id'] ?? null)
            || !is_array($payload['itens'] ?? null)
            || $payload['itens'] === []
        ) {
            throw new InvalidArgumentException('Order event contains an invalid payload.');
        }

        return $payload;
    }

    private function recordRejection(array $event, array $order, string $message): void
    {
        OrderReservation::create([
            'id' => (string) Str::uuid(),
            'event_id' => $event['event_id'],
            'order_id' => $order['pedido_id'],
            'status' => 'rejected',
            'message' => $message,
        ]);

        $this->statusEvents->record(
            $order['pedido_id'],
            $event['event_id'],
            $event['correlation_id'] ?? $event['event_id'],
            'failed',
            'rejected',
            $message
        );
    }
}
