<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Infrastructure\Messaging\EventConsumer;

class HealthConsumerOrders extends Command
{
    protected $signature = 'health:consume-orders';
    protected $description = 'Responde health-check do ms-invoicing';

    public function handle(): void
    {
        $this->info('Invoicing aguardando health-check...');

        app(EventConsumer::class)->consume(
            'infra.health.invoicing',
            function ($event) {

                return [
                    'status' => 'ok',
                    'service' => 'ms-invoicing',
                    'timestamp' => now()->toISOString()
                ];
            }
        );
    }
}
