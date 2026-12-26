<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Infrastructure\Messaging\RabbitMqEventPublisher;
use App\Models\OutboxEvent;
use Illuminate\Support\Facades\DB;

class PublishOutboxEvents extends Command
{
    protected $signature = 'app:publish-outbox-events';
    protected $description = 'Publish pending order events from the transactional outbox';

    public function handle(RabbitMqEventPublisher $publisher): int
    {
        $publishedCount = DB::transaction(function () use ($publisher): int {
            $events = OutboxEvent::whereNull('published_at')
                ->orderBy('created_at')
                ->limit(50)
                ->lockForUpdate()
                ->get();

            if ($events->isEmpty()) {
                return 0;
            }

            $publisher->publish($events->all());

            OutboxEvent::whereIn('id', $events->modelKeys())
                ->update(['published_at' => now()]);

            return $events->count();
        });

        $this->info("Published {$publishedCount} outbox event(s).");

        return self::SUCCESS;
    }
}
