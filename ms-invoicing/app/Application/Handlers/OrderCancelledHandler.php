<?php

namespace App\Application\Handlers;

use Acme\EventContracts\Events\PedidoCancelado;
use App\Infrastructure\Messaging\OrderStatusEventRecorder;
use App\Models\Invoice;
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
            || ! is_numeric($payload['valor_total'] ?? null)
            || ! is_array($payload['itens'] ?? null)
        ) {
            throw new InvalidArgumentException('Order cancellation event contains an invalid payload.');
        }

        $invoice = Invoice::query()
            ->where('order_id', $payload['pedido_id'])
            ->lockForUpdate()
            ->first();

        if ($invoice === null) {
            Invoice::create([
                'id' => (string) Str::uuid(),
                'event_id' => $event['event_id'],
                'order_id' => $payload['pedido_id'],
                'client_id' => $payload['cliente_id'],
                'total_amount' => number_format((float) $payload['valor_total'], 2, '.', ''),
                'items' => $payload['itens'],
                'status' => 'cancelled',
            ]);
        } elseif ($invoice->status !== 'cancelled') {
            $invoice->status = 'cancelled';
            $invoice->save();
        }

        $this->statusEvents->record(
            $payload['pedido_id'],
            $event['event_id'],
            $event['correlation_id'] ?? $event['event_id'],
            'cancelled',
            'cancelled',
            'Fatura cancelada.'
        );
    }
}
