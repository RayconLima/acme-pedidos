<?php

namespace App\Infrastructure\Messaging;

use App\Models\OutboxEvent;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use RuntimeException;

class RabbitMqEventPublisher
{
    /**
     * @param  list<OutboxEvent>  $events
     */
    public function publish(array $events): void
    {
        if ($events === []) {
            return;
        }

        $config = config('services.rabbitmq');
        $connection = new AMQPStreamConnection(
            $config['host'],
            $config['port'],
            $config['user'],
            $config['password'],
            $config['vhost']
        );
        $channel = null;
        $returnedMessage = null;
        $nacked = false;

        try {
            $channel = $connection->channel();
            $channel->exchange_declare($config['exchange'], 'topic', false, true, false);
            $channel->confirm_select();
            $channel->set_return_listener(
                function (int $replyCode, string $replyText, string $exchange, string $routingKey, AMQPMessage $message) use (&$returnedMessage): void {
                    $returnedMessage = sprintf(
                        'RabbitMQ returned event %s (code %d): %s (%s/%s).',
                        $message->get('message_id'),
                        $replyCode,
                        $replyText,
                        $exchange,
                        $routingKey
                    );
                }
            );
            $channel->set_nack_handler(function () use (&$nacked): void {
                $nacked = true;
            });

            foreach ($events as $event) {
                $message = new AMQPMessage(
                    json_encode($event->payload, JSON_THROW_ON_ERROR),
                    [
                        'content_type' => 'application/json',
                        'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                        'message_id' => $event->id,
                        'type' => $event->event_type,
                    ]
                );

                $channel->basic_publish($message, $config['exchange'], $event->event_type, true);
            }

            $channel->wait_for_pending_acks_returns(5);

            if ($returnedMessage !== null) {
                throw new RuntimeException($returnedMessage);
            }

            if ($nacked) {
                throw new RuntimeException('RabbitMQ negatively acknowledged an outbox event.');
            }
        } finally {
            if ($channel?->is_open()) {
                $channel->close();
            }

            if ($connection->isConnected()) {
                $connection->close();
            }
        }
    }
}
