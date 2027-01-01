<?php

namespace App\Application\Handlers;

use Acme\EventContracts\Events\PedidoCancelado;
use App\Infrastructure\Messaging\OrderStatusEventRecorder;
use App\Models\Shipment;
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
        ) {
            throw new InvalidArgumentException('Order cancellation event contains an invalid payload.');
        }

        $shipment = Shipment::query()
            ->where('order_id', $payload['pedido_id'])
            ->lockForUpdate()
            ->first();

        if (in_array($shipment?->status, ['shipped', 'delivered'], true)) {
            $this->statusEvents->record(
                $payload['pedido_id'],
                $event['event_id'],
                $event['correlation_id'] ?? $event['event_id'],
                'failed',
                'cancellation_rejected',
                'O envio já foi despachado e não pode ser cancelado.'
            );

            return;
        }

        if ($shipment === null) {
            $shipment = Shipment::create([
                'id' => (string) Str::uuid(),
                'event_id' => $event['event_id'],
                'order_id' => $payload['pedido_id'],
                'status' => 'cancelled',
            ]);
        } elseif ($shipment->status !== 'cancelled') {
            $shipment->status = 'cancelled';
            $shipment->save();
        }

        $this->statusEvents->record(
            $payload['pedido_id'],
            $event['event_id'],
            $event['correlation_id'] ?? $event['event_id'],
            'cancelled',
            'cancelled',
            'Envio cancelado antes do despacho.'
        );
    }
}
