<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Infrastructure\Messaging\EventConsumer;

class HealthConsumerOrders extends Command
{
    protected $signature = 'health:consume-orders';
    protected $description = 'Responde health-check do ms-notification';

    public function handle(): void
    {
        $this->info('Notification aguardando health-check...');

        app(EventConsumer::class)->consume(
            'infra.health.notification',
            function ($event) {

                return [
                    'status' => 'ok',
                    'service' => 'ms-notification',
                    'timestamp' => now()->toISOString()
                ];
            }
        );
    }
}
