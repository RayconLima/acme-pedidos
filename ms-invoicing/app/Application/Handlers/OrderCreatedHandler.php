<?php

namespace App\Application\Handlers;

use Acme\EventContracts\Events\PedidoCriado;
use App\Infrastructure\Messaging\OrderStatusEventRecorder;
use App\Models\Invoice;
use Illuminate\Support\Str;
use InvalidArgumentException;

class OrderCreatedHandler
{
    public function __construct(private OrderStatusEventRecorder $statusEvents) {}

    public function handle(array $event): void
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
            || !is_numeric($payload['valor_total'] ?? null)
            || !is_array($payload['itens'] ?? null)
        ) {
            throw new InvalidArgumentException('Order event contains an invalid payload.');
        }

        $existingInvoice = Invoice::query()->where('order_id', $payload['pedido_id'])->first();
        if ($existingInvoice?->status === 'cancelled') {
            $this->statusEvents->record(
                $payload['pedido_id'],
                $event['event_id'],
                $event['correlation_id'] ?? $event['event_id'],
                'cancelled',
                'cancelled',
                'Pedido já cancelado; nenhuma fatura foi emitida.'
            );

            return;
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

        $this->statusEvents->record(
            $payload['pedido_id'],
            $event['event_id'],
            $event['correlation_id'] ?? $event['event_id'],
            'completed',
            'issued',
            'Fatura emitida.'
        );
    }
}
