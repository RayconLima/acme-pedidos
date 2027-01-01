<?php

namespace App\Infrastructure\Messaging;

use Acme\EventContracts\Events\OrderServiceStatusUpdated;
use App\Models\OutboxEvent;
use Illuminate\Support\Str;

class OrderStatusEventRecorder
{
    public function record(
        string $orderId,
        string $originEventId,
        string $correlationId,
        string $state,
        string $status,
        string $message
    ): void {
        $event = new OrderServiceStatusUpdated(
            eventId: (string) Str::uuid(),
            correlationId: $correlationId,
            source: 'ms-notification',
            occurredAt: now()->toISOString(),
            orderId: $orderId,
            service: 'notification',
            state: $state,
            status: $status,
            message: $message,
            originEventId: $originEventId
        );

        OutboxEvent::create([
            'id' => $event->eventId(),
            'aggregate_id' => $orderId,
            'event_type' => $event->eventType(),
            'payload' => $event->toArray(),
        ]);
    }
}
