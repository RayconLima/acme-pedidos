<?php

namespace App\Infrastructure\Messaging;

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use Illuminate\Support\Str;

class RpcClient
{
    private ?string $response = null;
    private string $correlationId;

    public function call(string $routingKey, array $payload, int $timeout = 5): ?array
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

        // Cria fila temporária exclusiva para resposta
        list($callbackQueue, ,) = $channel->queue_declare(
            "",
            false,
            false,
            true,
            true
        );

        $this->correlationId = (string) Str::uuid();

        $channel->basic_consume(
            $callbackQueue,
            '',
            false,
            true,
            false,
            false,
            function ($rep) {
                if ($rep->get('correlation_id') === $this->correlationId) {
                    $this->response = $rep->body;
                }
            }
        );

        $msg = new AMQPMessage(
            json_encode($payload),
            [
                'correlation_id' => $this->correlationId,
                'reply_to'       => $callbackQueue,
                'delivery_mode'  => AMQPMessage::DELIVERY_MODE_PERSISTENT,
            ]
        );

        $channel->basic_publish(
            $msg,
            $config['exchange'],
            $routingKey
        );

        $start = time();

        while (!$this->response) {
            try {
                $channel->wait(null, false, $timeout);
            } catch (\PhpAmqpLib\Exception\AMQPTimeoutException) {
                break;
            }

            if (time() - $start > $timeout) {
                break;
            }
        }

        $channel->close();
        $connection->close();

        return $this->response
            ? json_decode($this->response, true)
            : null;
    }
}
