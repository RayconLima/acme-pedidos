<?php

namespace App\Console\Commands;

use App\Infrastructure\Messaging\RabbitMqEventPublisher;
use App\Models\DeadLetterEvent;
use App\Models\OutboxEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PhpAmqpLib\Wire\AMQPTable;

class ReplayEvent extends Command
{
    protected $signature = 'app:events:replay {eventId}';

    protected $description = 'Replay a dead-letter or outbox event by event_id';

    public function handle(RabbitMqEventPublisher $publisher): int
    {
        $eventId = (string) $this->argument('eventId');
        Log::info('event.replay.requested', [
            'event_id' => $eventId,
            'operator' => getenv('USER') ?: 'console',
        ]);

        $result = DB::transaction(function () use ($eventId, $publisher): ?array {
            $deadLetter = DeadLetterEvent::query()
                ->where('event_id', $eventId)
                ->whereNull('replayed_at')
                ->latest('failed_at')
                ->lockForUpdate()
                ->first();

            if ($deadLetter !== null) {
                $headers = $deadLetter->headers;
                unset(
                    $headers['x-retry-count'],
                    $headers['x-failure-record-id'],
                    $headers['x-failure-type'],
                    $headers['x-failure-class'],
                    $headers['x-death'],
                    $headers['x-first-death-queue'],
                    $headers['x-first-death-exchange'],
                    $headers['x-first-death-reason'],
                    $headers['x-last-death-queue'],
                    $headers['x-last-death-exchange'],
                    $headers['x-last-death-reason']
                );
                $headers['x-replay-id'] = (string) Str::uuid();
                $headers['x-replay-of'] = $deadLetter->id;
                $publisher->republish(
                    $deadLetter->body,
                    $deadLetter->exchange,
                    $deadLetter->routing_key,
                    [
                        'content_type' => 'application/json',
                        'message_id' => $deadLetter->event_id,
                        'type' => $deadLetter->event_type ?? '',
                        'application_headers' => new AMQPTable($headers),
                    ]
                );
                $deadLetter->replayed_at = now();
                $deadLetter->save();

                return ['dead_letter', $deadLetter->event_type, $deadLetter->source_queue];
            }

            $outboxEvent = OutboxEvent::query()->whereKey($eventId)->lockForUpdate()->first();
            if ($outboxEvent === null) {
                return null;
            }

            $publisher->publish([$outboxEvent]);
            if ($outboxEvent->published_at === null) {
                $outboxEvent->published_at = now();
                $outboxEvent->save();
            }

            return ['outbox', $outboxEvent->event_type, null];
        });

        if ($result === null) {
            $this->error("Event {$eventId} was not found in this service.");
            Log::warning('event.replay.not_found', [
                'event_id' => $eventId,
                'operator' => getenv('USER') ?: 'console',
            ]);

            return self::FAILURE;
        }

        [$source, $eventType, $queue] = $result;
        $this->info("Replayed {$source} event {$eventId}.");
        Log::info('event.replayed', [
            'event_id' => $eventId,
            'event_type' => $eventType,
            'source' => $source,
            'queue' => $queue,
            'operator' => getenv('USER') ?: 'console',
        ]);

        return self::SUCCESS;
    }
}
