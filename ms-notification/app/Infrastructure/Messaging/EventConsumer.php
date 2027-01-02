<?php

namespace App\Infrastructure\Messaging;

use Acme\EventContracts\Processing\EventFailureClassifier;
use Acme\EventContracts\Processing\Exceptions\BrokerNackException;
use Acme\EventContracts\Processing\Exceptions\NoRouteException;
use Acme\EventContracts\Processing\RetryPolicy;
use App\Models\DeadLetterEvent;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;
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
        $retryPolicy = new RetryPolicy($config['retry_delays_ms']);
        $failureClassifier = new EventFailureClassifier;

        $connection = null;
        $channel = null;

        try {
            $connection = new AMQPStreamConnection(
                $config['host'],
                $config['port'],
                $config['user'],
                $config['password'],
                $config['vhost']
            );
            $channel = $connection->channel();
            $channel->exchange_declare($config['exchange'], 'topic', false, true, false);
            $channel->exchange_declare($config['retry_exchange'], 'direct', false, true, false);
            $channel->exchange_declare($config['dead_letter_exchange'], 'direct', false, true, false);
            $channel->queue_declare($queue, false, true, false, false);
            $channel->queue_bind($queue, $config['exchange'], $routingKey);
            $deadLetterQueue = $queue.'.dead';
            $channel->queue_declare($deadLetterQueue, false, true, false, false);
            $channel->queue_bind($deadLetterQueue, $config['dead_letter_exchange'], $queue);

            foreach ($config['retry_delays_ms'] as $index => $delay) {
                $attempt = $index + 1;
                $retryQueue = $queue.'.retry.'.$attempt;
                $channel->queue_declare(
                    $retryQueue,
                    false,
                    true,
                    false,
                    false,
                    false,
                    new AMQPTable([
                        'x-message-ttl' => $delay,
                        'x-dead-letter-exchange' => $config['exchange'],
                        'x-dead-letter-routing-key' => $routingKey,
                    ])
                );
                $channel->queue_bind($retryQueue, $config['retry_exchange'], $queue.'.retry.'.$attempt);
            }

            $channel->confirm_select();
            $returnedMessage = null;
            $nacked = false;
            $channel->set_return_listener(
                function (int $replyCode, string $replyText, string $exchange, string $key, AMQPMessage $message) use (&$returnedMessage): void {
                    $returnedMessage = sprintf(
                        'RabbitMQ returned message %s (code %d): %s (%s/%s).',
                        $message->get('message_id'),
                        $replyCode,
                        $replyText,
                        $exchange,
                        $key
                    );
                }
            );
            $channel->set_nack_handler(function () use (&$nacked): void {
                $nacked = true;
            });
            $channel->basic_qos(null, 1, false);

            $channel->basic_consume(
                $queue,
                '',
                false,
                false,
                false,
                false,
                function (AMQPMessage $message) use (
                    $handler,
                    $afterProcess,
                    $channel,
                    $queue,
                    $routingKey,
                    $config,
                    $retryPolicy,
                    $failureClassifier,
                    &$returnedMessage,
                    &$nacked
                ): void {
                    try {
                        $payload = json_decode($message->body, true, 512, JSON_THROW_ON_ERROR);
                        if (! is_array($payload)) {
                            throw new InvalidArgumentException('Event payload must be a JSON object or array.');
                        }

                        $eventId = $payload['event_id'] ?? $message->get('message_id');
                        $eventType = $payload['event_type'] ?? $message->get('type');
                        $response = $handler($payload);

                        if ($afterProcess !== null) {
                            $afterProcess();
                        }

                        if ($response && $message->has('reply_to')) {
                            $reply = new AMQPMessage(
                                json_encode($response, JSON_THROW_ON_ERROR),
                                ['correlation_id' => $message->get('correlation_id')]
                            );
                            $this->publishConfirmed($channel, $reply, '', $message->get('reply_to'), false, $returnedMessage, $nacked);
                        }

                        $message->ack();
                        Log::info('Event processed.', [
                            'service_name' => 'ms-notification',
                            'event_id' => $eventId,
                            'event_type' => $eventType,
                        ]);
                    } catch (Throwable $exception) {
                        $failureType = $failureClassifier->classify($exception);
                        $headers = $this->headers($message);
                        $retriesCompleted = max(0, (int) ($headers['x-retry-count'] ?? 0));
                        $delay = $failureClassifier->isPermanent($exception)
                            ? null
                            : $retryPolicy->delayForRetry($retriesCompleted);

                        try {
                            if ($delay !== null) {
                                $this->publishRetry(
                                    $channel,
                                    $message,
                                    $queue,
                                    $routingKey,
                                    $retriesCompleted + 1,
                                    $config['retry_exchange'],
                                    $config['exchange'],
                                    $returnedMessage,
                                    $nacked
                                );
                                $disposition = 'retry';
                            } else {
                                $this->publishDeadLetter(
                                    $channel,
                                    $message,
                                    $payload ?? null,
                                    $queue,
                                    $routingKey,
                                    $retriesCompleted,
                                    $config['exchange'],
                                    $config['dead_letter_exchange'],
                                    $failureType,
                                    $exception,
                                    $returnedMessage,
                                    $nacked
                                );
                                $disposition = 'dead_letter';
                            }

                            $message->ack();
                            Log::warning('Event delivery moved after processing failure.', [
                                'service_name' => 'ms-notification',
                                'event_id' => $payload['event_id'] ?? $message->get('message_id'),
                                'event_type' => $payload['event_type'] ?? $message->get('type'),
                                'failure_type' => $failureType,
                                'error_class' => $exception::class,
                                'disposition' => $disposition,
                                'retry_count' => $retriesCompleted,
                            ]);
                        } catch (Throwable $transferException) {
                            Log::error('Could not transfer failed event; original delivery will be requeued.', [
                                'service_name' => 'ms-notification',
                                'event_id' => $payload['event_id'] ?? $message->get('message_id'),
                                'event_type' => $payload['event_type'] ?? $message->get('type'),
                                'failure_type' => $failureClassifier->classify($transferException),
                                'processing_failure_type' => $failureType,
                                'error_class' => $transferException::class,
                            ]);
                            $message->nack(false, true);
                        }
                    }
                }
            );

            while ($channel->is_consuming()) {
                $channel->wait();
            }
        } catch (Throwable $exception) {
            $failureType = $failureClassifier->classify($exception);
            Log::error('Event consumer stopped.', [
                'service_name' => 'ms-notification',
                'queue' => $queue,
                'failure_type' => $failureType,
                'error_class' => $exception::class,
            ]);

            if ($failureType === 'broker_connection') {
                throw new \Acme\EventContracts\Processing\Exceptions\BrokerConnectionException(
                    'RabbitMQ consumer connection failed.',
                    0,
                    $exception
                );
            }

            throw $exception;
        } finally {
            if ($channel?->is_open()) {
                $channel->close();
            }

            if ($connection?->isConnected()) {
                $connection->close();
            }
        }
    }

    private function publishRetry(
        $channel,
        AMQPMessage $message,
        string $queue,
        string $routingKey,
        int $retryCount,
        string $retryExchange,
        string $exchange,
        ?string &$returnedMessage,
        bool &$nacked
    ): void {
        $headers = $this->headers($message);
        $headers['x-retry-count'] = $retryCount;
        $headers['x-original-exchange'] = $exchange;
        $headers['x-original-routing-key'] = $routingKey;
        $retryMessage = $this->forwardedMessage($message, $headers);
        $retryRoutingKey = $queue.'.retry.'.$retryCount;
        $this->publishConfirmed($channel, $retryMessage, $retryExchange, $retryRoutingKey, true, $returnedMessage, $nacked);
    }

    private function publishDeadLetter(
        $channel,
        AMQPMessage $message,
        mixed $payload,
        string $queue,
        string $routingKey,
        int $retryCount,
        string $exchange,
        string $deadLetterExchange,
        string $failureType,
        Throwable $exception,
        ?string &$returnedMessage,
        bool &$nacked
    ): void {
        $headers = $this->headers($message);
        $candidateFailureRecordId = $headers['x-failure-record-id'] ?? null;
        $failureRecordId = is_string($candidateFailureRecordId) && Str::isUuid($candidateFailureRecordId)
            ? $candidateFailureRecordId
            : (string) Str::uuid();
        $headers['x-failure-record-id'] = $failureRecordId;
        $headers['x-original-exchange'] = $exchange;
        $headers['x-original-routing-key'] = $routingKey;
        $headers['x-failure-type'] = $failureType;
        $headers['x-failure-class'] = $exception::class;
        $eventId = is_array($payload) && is_string($payload['event_id'] ?? null)
            ? $payload['event_id']
            : ($message->get('message_id') ?: $failureRecordId);
        $eventType = is_array($payload) && is_string($payload['event_type'] ?? null)
            ? $payload['event_type']
            : $message->get('type');

        DeadLetterEvent::query()->updateOrCreate(
            ['id' => $failureRecordId],
            [
                'event_id' => $eventId,
                'event_type' => is_string($eventType) ? $eventType : null,
                'source_queue' => $queue,
                'exchange' => $exchange,
                'routing_key' => $routingKey,
                'body' => $message->body,
                'headers' => $headers,
                'failure_type' => $failureType,
                'failure_reason' => $exception::class,
                'attempts' => $retryCount,
                'failed_at' => now(),
            ]
        );

        $deadMessage = $this->forwardedMessage($message, $headers);
        $this->publishConfirmed($channel, $deadMessage, $deadLetterExchange, $queue, true, $returnedMessage, $nacked);
    }

    /**
     * @return array<string, mixed>
     */
    private function headers(AMQPMessage $message): array
    {
        $headers = $message->get('application_headers');
        $nativeHeaders = $headers instanceof AMQPTable ? $headers->getNativeData() : [];
        unset(
            $nativeHeaders['x-death'],
            $nativeHeaders['x-first-death-queue'],
            $nativeHeaders['x-first-death-exchange'],
            $nativeHeaders['x-first-death-reason'],
            $nativeHeaders['x-last-death-queue'],
            $nativeHeaders['x-last-death-exchange'],
            $nativeHeaders['x-last-death-reason']
        );

        return $nativeHeaders;
    }

    /**
     * @param  array<string, mixed>  $headers
     */
    private function forwardedMessage(AMQPMessage $message, array $headers): AMQPMessage
    {
        $properties = $message->get_properties();
        $properties['delivery_mode'] = AMQPMessage::DELIVERY_MODE_PERSISTENT;
        $properties['application_headers'] = new AMQPTable($headers);

        return new AMQPMessage($message->body, $properties);
    }

    private function publishConfirmed(
        $channel,
        AMQPMessage $message,
        string $exchange,
        string $routingKey,
        bool $mandatory,
        ?string &$returnedMessage,
        bool &$nacked
    ): void {
        $returnedMessage = null;
        $nacked = false;
        $channel->basic_publish($message, $exchange, $routingKey, $mandatory);
        $channel->wait_for_pending_acks_returns(5);

        if ($returnedMessage !== null) {
            throw new NoRouteException($returnedMessage);
        }

        if ($nacked) {
            throw new BrokerNackException('RabbitMQ negatively acknowledged a message.');
        }
    }
}
