<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Infrastructure\Messaging\EventConsumer;

class HealthConsumerInventory extends Command
{
    protected $signature = 'health:consume-inventory';
    protected $description = 'Responde health-check do inventory';

    public function handle(): void
    {
        $this->info('Orders aguardando health-check...');

        app(EventConsumer::class)->consume(
            'infra.health.orders',
            function ($event) {
                return [
                    'status' => 'ok',
                    'service' => 'ms-orders',
                    'timestamp' => now()->toISOString(),
                ];
            }
        );
    }
}
