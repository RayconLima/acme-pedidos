<?php

namespace App\Console\Commands;

use App\Models\DeadLetterEvent;
use App\Models\OutboxEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class InspectEvent extends Command
{
    protected $signature = 'app:events:inspect {eventId}';

    protected $description = 'Inspect an outbox or dead-letter event by event_id';

    public function handle(): int
    {
        $eventId = (string) $this->argument('eventId');
        $deadLetter = DeadLetterEvent::query()
            ->where('event_id', $eventId)
            ->latest('failed_at')
            ->first();

        if ($deadLetter !== null) {
            $this->line("Event ID: {$deadLetter->event_id}");
            $this->line('Type: '.($deadLetter->event_type ?? 'unknown'));
            $this->line("Queue: {$deadLetter->source_queue}");
            $this->line("Failure: {$deadLetter->failure_type} ({$deadLetter->failure_reason})");
            $this->line("Retries: {$deadLetter->attempts}");
            $this->line("Failed at: {$deadLetter->failed_at?->toISOString()}");
            $this->line('Replayed at: '.($deadLetter->replayed_at?->toISOString() ?? 'never'));
            Log::info('event.dead_letter.inspected', [
                'event_id' => $eventId,
                'failure_type' => $deadLetter->failure_type,
                'operator' => getenv('USER') ?: 'console',
            ]);

            return self::SUCCESS;
        }

        $outboxEvent = OutboxEvent::query()->find($eventId);
        if ($outboxEvent !== null) {
            $this->line("Event ID: {$outboxEvent->id}");
            $this->line("Type: {$outboxEvent->event_type}");
            $this->line('State: '.($outboxEvent->published_at === null ? 'pending' : 'published'));
            $this->line('Created at: '.$outboxEvent->created_at?->toISOString());
            Log::info('event.outbox.inspected', [
                'event_id' => $eventId,
                'published' => $outboxEvent->published_at !== null,
                'operator' => getenv('USER') ?: 'console',
            ]);

            return self::SUCCESS;
        }

        $this->error("Event {$eventId} was not found in this service.");
        Log::warning('event.inspect.not_found', [
            'event_id' => $eventId,
            'operator' => getenv('USER') ?: 'console',
        ]);

        return self::FAILURE;
    }
}
