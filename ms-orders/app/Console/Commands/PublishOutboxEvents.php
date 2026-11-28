<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\OutboxEvent;

class PublishOutboxEvents extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:publish-outbox-events';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        OutboxEvent::whereNull('published_at')
            ->orderBy('created_at')
            ->limit(50)
            ->each(function ($event) {

                // TODO: Publica no broker
                // $this->broker->publish(...);

                $event->update([
                    'published_at' => now(),
                ]);
            });

    }
}
