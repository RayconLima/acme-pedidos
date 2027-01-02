<?php

namespace App\Application\Handlers;

use Acme\EventContracts\Events\PedidoCancelado;
use App\Infrastructure\Messaging\OrderStatusEventRecorder;
use App\Models\OrderNotification;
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
            || ! is_string($payload['cliente_id'] ?? null)
            || ! is_array($payload['itens'] ?? null)
        ) {
            throw new InvalidArgumentException('Order cancellation event contains an invalid payload.');
        }

        $notification = OrderNotification::query()
            ->where('order_id', $payload['pedido_id'])
            ->lockForUpdate()
            ->first();

        if ($notification === null) {
            OrderNotification::create([
                'id' => (string) Str::uuid(),
                'event_id' => $event['event_id'],
                'order_id' => $payload['pedido_id'],
                'client_id' => $payload['cliente_id'],
                'status' => 'cancelled',
                'payload' => [
                    'type' => 'order_cancelled',
                    'total_amount' => $payload['valor_total'] ?? null,
                    'items' => $payload['itens'],
                ],
            ]);
        } elseif ($notification->status !== 'cancelled') {
            $notification->status = 'cancelled';
            $notificationPayload = $notification->payload ?? [];
            $notificationPayload['type'] = 'order_cancelled';
            $notification->payload = $notificationPayload;
            $notification->save();
        }

        $this->statusEvents->record(
            $payload['pedido_id'],
            $event['event_id'],
            $event['correlation_id'] ?? $event['event_id'],
            'cancelled',
            'cancelled',
            'Notificação pendente cancelada.'
        );
    }
}
