<?php

namespace App\Console\Commands;

use App\Infrastructure\Messaging\OrderStatusOutboxPublisher;
use Illuminate\Console\Command;

class PublishOrderStatusEvents extends Command
{
    protected $signature = 'app:publish-order-status-events';

    protected $description = 'Publish pending service status events from the outbox';

    public function handle(OrderStatusOutboxPublisher $publisher): int
    {
        $count = $publisher->publishPending();
        $this->info("Published {$count} order status event(s).");

        return self::SUCCESS;
    }
}
