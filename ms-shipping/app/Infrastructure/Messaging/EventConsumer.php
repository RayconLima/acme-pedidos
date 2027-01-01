<?php

namespace App\Infrastructure\Messaging;

use App\Models\ProcessedEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use Throwable;

class EventConsumer
{
    public function consume(
        string $routingKey,
        callable $handler,
        ?string $queue = null,
        ?callable $afterProcess = null
    ): void {
        $config = config('services.rabbitmq');
        $queue ??= $config['queue'];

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
            $queue,
            false,
            true,
            false,
            false
        );

        $channel->queue_bind(
            $queue,
            $config['exchange'],
            $routingKey
        );

        $channel->basic_consume(
            $queue,
            '',
            false,
            false,
            false,
            false,
            function ($msg) use ($handler, $channel, $afterProcess) {
                try {
                    $payload = json_decode($msg->body, true, 512, JSON_THROW_ON_ERROR);
                    $eventId = $payload['event_id'] ?? $msg->get('message_id');
                    $eventType = $payload['event_type'] ?? $msg->get('type');
                    $occurredAt = $payload['occurred_at'] ?? now()->toIso8601String();

                    $response = null;
                    $hasEventIdentity = is_string($eventId) && $eventId !== ''
                        && is_string($eventType) && $eventType !== '';

                    if ($hasEventIdentity) {
                        try {
                            DB::transaction(function () use ($eventId, $eventType, $occurredAt, $payload, $handler, &$response): void {
                                ProcessedEvent::create([
                                    'event_id' => $eventId,
                                    'event_type' => $eventType,
                                    'occurred_at' => $occurredAt,
                                ]);

                                $response = $handler($payload);
                            });
                        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                            Log::info('Evento duplicado ignorado.', [
                                'service_name' => 'ms-shipping',
                                'event_id' => $eventId,
                                'event_type' => $eventType,
                            ]);
                        }
                    } else {
                        $response = $handler($payload);
                    }

                    if ($afterProcess !== null) {
                        $afterProcess();
                    }

                    if ($response && $msg->has('reply_to')) {
                        $reply = new AMQPMessage(
                            json_encode($response, JSON_THROW_ON_ERROR),
                            [
                                'correlation_id' => $msg->get('correlation_id'),
                            ]
                        );

                        $channel->basic_publish(
                            $reply,
                            '',
                            $msg->get('reply_to')
                        );
                    }

                    Log::info('Evento processado.', [
                        'service_name' => 'ms-shipping',
                        'event_id' => $eventId,
                        'event_type' => $eventType,
                    ]);
                    $msg->ack();
                } catch (Throwable $exception) {
                    Log::error('Falha ao processar evento.', [
                        'service_name' => 'ms-shipping',
                        'event_id' => $msg->get('message_id'),
                        'event_type' => $msg->get('type'),
                        'error' => $exception->getMessage(),
                    ]);
                    $msg->nack(false, false);
                }
            }
        );

        while ($channel->is_consuming()) {
            $channel->wait();
        }
    }
}
