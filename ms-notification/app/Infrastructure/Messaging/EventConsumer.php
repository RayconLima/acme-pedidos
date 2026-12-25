<?php

namespace App\Infrastructure\Messaging;

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

class EventConsumer
{
    public function consume(string $routingKey, callable $handler, ?string $queueName = null): void
    {
        $config = config('services.rabbitmq');
        $queueName ??= $config['queue'];

        $connection = new AMQPStreamConnection(
            $config['host'],
            $config['port'],
            $config['user'],
            $config['password'],
            $config['vhost']
        );

        $channel = $connection->channel();

        $channel->exchange_declare(
            $config['exchange'],
            'topic',
            false,
            true,
            false
        );

        $channel->queue_declare(
            $queueName,
            false,
            true,
            false,
            false
        );

        $channel->queue_bind(
            $queueName,
            $config['exchange'],
            $routingKey
        );

        $channel->basic_consume(
            $queueName,
            '',
            false,
            false,
            false,
            false,
            function ($msg) use ($handler, $channel) {

                $payload = json_decode($msg->body, true);

                $response = $handler($payload);

                if ($response && $msg->has('reply_to')) {
                    $reply = new AMQPMessage(
                        json_encode($response),
                        [
                            'correlation_id' => $msg->get('correlation_id')
                        ]
                    );

                    $channel->basic_publish(
                        $reply,
                        '',
                        $msg->get('reply_to')
                    );
                }

                $msg->ack();
            }
        );

        while ($channel->is_consuming()) {
            $channel->wait();
        }
    }
}
