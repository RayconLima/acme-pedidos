<?php

namespace App\Console\Commands;

use Acme\EventContracts\Events\PedidoCancelado;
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
        OrderCancelledHandler $handler,
        OrderStatusOutboxPublisher $outboxPublisher
    ): int {
        $consumer->consume(
            PedidoCancelado::EVENT_TYPE,
            fn (array $event) => $handler->handle($event),
            config('services.rabbitmq.cancellation_queue'),
            fn () => $outboxPublisher->publishPending()
        );

        return self::SUCCESS;
    }
}
