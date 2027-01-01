<?php

namespace App\Infrastructure\Messaging;

use Acme\EventContracts\Events\OrderServiceStatusUpdated;
use App\Models\OutboxEvent;
use Illuminate\Support\Facades\DB;

class OrderStatusOutboxPublisher
{
    public function __construct(private RabbitMqEventPublisher $publisher) {}

    public function publishPending(): int
    {
        return DB::transaction(function (): int {
            $events = OutboxEvent::query()
                ->where('event_type', OrderServiceStatusUpdated::EVENT_TYPE)
                ->whereNull('published_at')
                ->orderBy('created_at')
                ->limit(50)
                ->lockForUpdate()
                ->get();

            if ($events->isEmpty()) {
                return 0;
            }

            $this->publisher->publish($events->all());

            OutboxEvent::query()
                ->whereIn('id', $events->modelKeys())
                ->update(['published_at' => now()]);

            return $events->count();
        });
    }
}
