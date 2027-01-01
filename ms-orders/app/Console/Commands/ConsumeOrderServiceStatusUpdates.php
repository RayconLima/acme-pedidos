<?php

namespace App\Console\Commands;

use Acme\EventContracts\Events\OrderServiceStatusUpdated;
use Acme\EventContracts\Processing\IdempotentEventProcessor;
use App\Application\Handlers\OrderServiceStatusUpdatedHandler;
use App\Infrastructure\Messaging\EventConsumer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ConsumeOrderServiceStatusUpdates extends Command
{
    protected $signature = 'app:consume-order-service-status-updates';

    protected $description = 'Project service status events into order lifecycle state';

    public function handle(
        EventConsumer $consumer,
        IdempotentEventProcessor $processor,
        OrderServiceStatusUpdatedHandler $handler
    ): int {
        $consumer->consume(
            OrderServiceStatusUpdated::EVENT_TYPE,
            function (array $event) use ($processor, $handler): ?array {
                $processed = $processor->process(
                    $event,
                    fn (array $message) => $handler->handle($message)
                );

                Log::info($processed ? 'Order status projected.' : 'Duplicate order status event ignored.', [
                    'service_name' => 'ms-orders',
                    'event_id' => $event['event_id'],
                    'event_type' => $event['event_type'],
                ]);

                return null;
            },
            config('services.rabbitmq.status_queue')
        );

        return self::SUCCESS;
    }
}
