<?php

namespace App\Infrastructure\Messaging;

use Acme\EventContracts\Processing\EventFailureClassifier;
use Acme\EventContracts\Processing\Exceptions\BrokerConnectionException;
use Acme\EventContracts\Processing\Exceptions\BrokerNackException;
use Acme\EventContracts\Processing\Exceptions\NoRouteException;
use App\Models\OutboxEvent;
use Illuminate\Support\Facades\Log;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use Throwable;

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
        $connection = null;
        $channel = null;

        try {
            $connection = $this->connect($config);
            $channel = $connection->channel();
            $channel->exchange_declare($config['exchange'], 'topic', false, true, false);
            $this->publishConfirmed($channel, function () use ($channel, $events, $config): void {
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
            });
        } catch (Throwable $exception) {
            Log::error('rabbitmq.outbox.publish_failed', [
                'failure_type' => (new EventFailureClassifier)->classify($exception),
                'error_class' => $exception::class,
                'event_ids' => array_map(static fn (OutboxEvent $event): string => $event->id, $events),
            ]);
            $this->throwTyped($exception);
        } finally {
            if ($channel?->is_open()) {
                $channel->close();
            }

            if ($connection?->isConnected()) {
                $connection->close();
            }
        }
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    public function republish(string $body, string $exchange, string $routingKey, array $properties): void
    {
        $config = config('services.rabbitmq');
        $connection = null;
        $channel = null;

        try {
            $connection = $this->connect($config);
            $channel = $connection->channel();
            $channel->exchange_declare($exchange, $exchange === $config['exchange'] ? 'topic' : 'direct', false, true, false);
            $message = new AMQPMessage($body, [
                ...$properties,
                'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
            ]);
            $this->publishConfirmed(
                $channel,
                fn () => $channel->basic_publish($message, $exchange, $routingKey, true)
            );
        } catch (Throwable $exception) {
            Log::error('rabbitmq.event.republish_failed', [
                'failure_type' => (new EventFailureClassifier)->classify($exception),
                'error_class' => $exception::class,
                'message_id' => $properties['message_id'] ?? null,
            ]);
            $this->throwTyped($exception);
        } finally {
            if ($channel?->is_open()) {
                $channel->close();
            }

            if ($connection?->isConnected()) {
                $connection->close();
            }
        }
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function connect(array $config): AMQPStreamConnection
    {
        try {
            return new AMQPStreamConnection(
                $config['host'],
                $config['port'],
                $config['user'],
                $config['password'],
                $config['vhost']
            );
        } catch (Throwable $exception) {
            throw new BrokerConnectionException('Could not connect to RabbitMQ.', 0, $exception);
        }
    }

    private function publishConfirmed(AMQPChannel $channel, callable $publish): void
    {
        $channel->confirm_select();
        $returnedMessage = null;
        $nacked = false;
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

        $publish();
        $channel->wait_for_pending_acks_returns(5);

        if ($returnedMessage !== null) {
            throw new NoRouteException($returnedMessage);
        }

        if ($nacked) {
            throw new BrokerNackException('RabbitMQ negatively acknowledged an outbox event.');
        }
    }

    private function throwTyped(Throwable $exception): never
    {
        if (
            $exception instanceof NoRouteException
            || $exception instanceof BrokerNackException
            || $exception instanceof BrokerConnectionException
        ) {
            throw $exception;
        }

        if (is_a($exception, 'PhpAmqpLib\\Exception\\AMQPExceptionInterface')) {
            throw new BrokerConnectionException('RabbitMQ connection failed while publishing.', 0, $exception);
        }

        throw $exception;
    }
}
