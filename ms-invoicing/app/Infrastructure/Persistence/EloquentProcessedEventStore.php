<?php

namespace App\Infrastructure\Persistence;

use Acme\EventContracts\Processing\ProcessedEventStore;
use Illuminate\Support\Facades\DB;

class EloquentProcessedEventStore implements ProcessedEventStore
{
    public function processOnce(
        string $eventId,
        string $eventType,
        string $occurredAt,
        callable $handler
    ): bool {
        return DB::transaction(function () use ($eventId, $eventType, $occurredAt, $handler): bool {
            $inserted = DB::table('processed_events')->insertOrIgnore([
                'event_id' => $eventId,
                'event_type' => $eventType,
                'occurred_at' => $occurredAt,
                'processed_at' => now(),
            ]);

            if ($inserted === 0) {
                return false;
            }

            $handler();

            return true;
        });
    }
}
