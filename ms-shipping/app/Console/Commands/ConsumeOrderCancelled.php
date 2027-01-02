<?php

namespace App\Console\Commands;

use Acme\EventContracts\Events\PedidoCancelado;
use Acme\EventContracts\Processing\IdempotentEventProcessor;
use App\Application\Handlers\OrderCancelledHandler;
use App\Infrastructure\Messaging\EventConsumer;
use App\Infrastructure\Messaging\OrderStatusOutboxPublisher;
use Illuminate\Console\Command;

class ConsumeOrderCancelled extends Command
{
    protected $signature = 'app:consume-order-cancelled';

    protected $description = 'Cancel shipments that have not been dispatched';

    public function handle(
        EventConsumer $consumer,
        IdempotentEventProcessor $processor,
        OrderCancelledHandler $handler,
        OrderStatusOutboxPublisher $outboxPublisher
    ): int {
        $consumer->consume(
            PedidoCancelado::EVENT_TYPE,
            function (array $event) use ($processor, $handler): ?array {
                $processor->process($event, fn (array $message) => $handler->handle($message));

                return null;
            },
            config('services.rabbitmq.cancellation_queue'),
            fn () => $outboxPublisher->publishPending()
        );

        return self::SUCCESS;
    }
}
