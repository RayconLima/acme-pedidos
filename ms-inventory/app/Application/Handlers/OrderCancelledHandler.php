<?php

namespace App\Application\Handlers;

use Acme\EventContracts\Events\PedidoCancelado;
use App\Infrastructure\Messaging\OrderStatusEventRecorder;
use App\Models\OrderReservation;
use App\Models\StockItem;
use Illuminate\Support\Str;
use InvalidArgumentException;

class OrderCancelledHandler
{
    public function __construct(private OrderStatusEventRecorder $statusEvents) {}

    public function handle(array $event): void
    {
        $payload = $event['payload'] ?? null;

        if (
            ($event['event_type'] ?? null) !== PedidoCancelado::EVENT_TYPE
            || ! is_string($event['event_id'] ?? null)
            || ! is_array($payload)
            || ! is_string($payload['pedido_id'] ?? null)
            || ! is_array($payload['itens'] ?? null)
        ) {
            throw new InvalidArgumentException('Order cancellation event contains an invalid payload.');
        }

        $reservation = OrderReservation::query()
            ->where('order_id', $payload['pedido_id'])
            ->lockForUpdate()
            ->first();

        if ($reservation?->status === 'reserved') {
            $quantities = $this->quantities($payload['itens']);
            if ($quantities === []) {
                $this->recordCompensationFailure(
                    $event,
                    $payload['pedido_id'],
                    'Não foi possível identificar os itens reservados para liberar.'
                );

                return;
            }

            $stocks = StockItem::query()
                ->whereIn('id_product', array_keys($quantities))
                ->orderBy('id_product')
                ->lockForUpdate()
                ->get()
                ->keyBy('id_product');

            foreach ($quantities as $productId => $quantity) {
                $stock = $stocks->get($productId);

                if ($stock === null || (float) $stock->quantity_reserved < $quantity) {
                    $this->recordCompensationFailure(
                        $event,
                        $payload['pedido_id'],
                        "Não foi possível liberar o estoque reservado para o produto {$productId}."
                    );

                    return;
                }
            }

            foreach ($quantities as $productId => $quantity) {
                $stock = $stocks->get($productId);
                $stock->quantity_available = (float) $stock->quantity_available + $quantity;
                $stock->quantity_reserved = (float) $stock->quantity_reserved - $quantity;
                $stock->save();
            }
        }

        if ($reservation === null) {
            $reservation = OrderReservation::create([
                'id' => (string) Str::uuid(),
                'event_id' => $event['event_id'],
                'order_id' => $payload['pedido_id'],
                'status' => 'cancelled',
                'message' => $payload['motivo'] ?? null,
            ]);
        } else {
            $reservation->status = 'cancelled';
            $reservation->message = $payload['motivo'] ?? null;
            $reservation->save();
        }

        $this->statusEvents->record(
            $payload['pedido_id'],
            $event['event_id'],
            $event['correlation_id'] ?? $event['event_id'],
            'cancelled',
            'cancelled',
            'Reserva de estoque compensada.'
        );
    }

    private function quantities(array $items): array
    {
        $quantities = [];

        foreach ($items as $item) {
            if (
                ! is_array($item)
                || ! is_string($item['product_id'] ?? null)
                || ! is_int($item['quantity'] ?? null)
                || $item['quantity'] < 1
            ) {
                throw new InvalidArgumentException('Order cancellation event contains an invalid item.');
            }

            $productId = $item['product_id'];
            $current = $quantities[$productId] ?? 0;

            if ($item['quantity'] > PHP_INT_MAX - $current) {
                throw new InvalidArgumentException('Order cancellation event contains an excessive quantity.');
            }

            $quantities[$productId] = $current + $item['quantity'];
        }

        return $quantities;
    }

    private function recordCompensationFailure(array $event, string $orderId, string $message): void
    {
        $reservation = OrderReservation::query()->where('order_id', $orderId)->first();
        if ($reservation !== null) {
            $reservation->status = 'compensation_failed';
            $reservation->message = $message;
            $reservation->save();
        }

        $this->statusEvents->record(
            $orderId,
            $event['event_id'],
            $event['correlation_id'] ?? $event['event_id'],
            'failed',
            'compensation_failed',
            $message
        );
    }
}
