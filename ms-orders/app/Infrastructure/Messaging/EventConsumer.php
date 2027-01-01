<?php

namespace App\Infrastructure\Messaging;

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

class EventConsumer
{
    public function consume(string $routingKey, callable $handler, ?string $queue = null): void
    {
        $config = config('services.rabbitmq');

        $connection = new AMQPStreamConnection(
            $config['host'],
            $config['port'],
            $config['user'],
            $config['password'],
            $config['vhost']
        );

        $channel = $connection->channel();

        $exchange = $config['exchange'];
        $queue ??= $config['queue'];

        $channel->exchange_declare($exchange, 'topic', false, true, false);
        $channel->queue_declare($queue, false, true, false, false);
        $channel->queue_bind($queue, $exchange, $routingKey);

        $channel->basic_qos(null, 1, null);

        $channel->basic_consume(
            $queue,
            '',
            false,
            false,
            false,
            false,
            function ($msg) use ($handler, $channel) {
                try {
                    $payload = json_decode($msg->body, true);

                    $response = $handler($payload, $msg);

                    if ($response && $msg->has('reply_to')) {
                        $replyMsg = new AMQPMessage(
                            json_encode($response),
                            [
                                'correlation_id' => $msg->get('correlation_id'),
                                'delivery_mode'  => AMQPMessage::DELIVERY_MODE_NON_PERSISTENT
                            ]
                        );

                        $channel->basic_publish($replyMsg, '', $msg->get('reply_to'));
                    }

                    $msg->ack();

                } catch (\Throwable $e) {
                    \Log::error('Erro ao processar evento', [
                        'error' => $e->getMessage(),
                        'body'  => $msg->body
                    ]);

                    $msg->nack(false, true);
                }
            }
        );

        while ($channel->is_consuming()) {
            $channel->wait();
        }
    }
}
