<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Infrastructure\Messaging\EventConsumer;

class HealthConsumerOrders extends Command
{
    protected $signature = 'health:consume-orders';
    protected $description = 'Responde health-check do ms-orders';

    public function handle(): void
    {
        $this->info('Inventory aguardando health-check...');

        app(EventConsumer::class)->consume(
            'infra.health.inventory',
            function ($event) {

                return [
                    'status' => 'ok',
                    'service' => 'ms-inventory',
                    'timestamp' => now()->toISOString()
                ];
            }
        );
    }
}
