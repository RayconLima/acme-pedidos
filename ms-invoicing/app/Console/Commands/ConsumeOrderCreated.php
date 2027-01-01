<?php

namespace App\Console\Commands;

use Acme\EventContracts\Events\PedidoCriado;
use Acme\EventContracts\Processing\IdempotentEventProcessor;
use App\Application\Handlers\OrderCreatedHandler;
use App\Infrastructure\Messaging\EventConsumer;
use App\Infrastructure\Messaging\OrderStatusOutboxPublisher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ConsumeOrderCreated extends Command
{
    protected $signature = 'app:consume-order-created';

    protected $description = 'Consume pedido.criado.v1 events and create local invoices';

    public function handle(
        EventConsumer $consumer,
        IdempotentEventProcessor $processor,
        OrderCreatedHandler $handler,
        OrderStatusOutboxPublisher $outboxPublisher
    ): int {
        $consumer->consume(
            PedidoCriado::EVENT_TYPE,
            function (array $event) use ($processor, $handler, $outboxPublisher): ?array {
                $processed = $processor->process(
                    $event,
                    fn (array $message) => $handler->handle($message)
                );
                $outboxPublisher->publishPending();

                Log::info($processed ? 'Order invoice created.' : 'Duplicate order event ignored.', [
                    'service_name' => 'ms-invoicing',
                    'event_id' => $event['event_id'],
                    'event_type' => $event['event_type'],
                ]);

                return null;
            },
            config('services.rabbitmq.orders_queue')
        );

        return self::SUCCESS;
    }
}
