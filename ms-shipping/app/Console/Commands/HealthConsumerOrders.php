<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Infrastructure\Messaging\EventConsumer;

class HealthConsumerOrders extends Command
{
    protected $signature = 'health:consume-orders';
    protected $description = 'Responde health-check do ms-shipping';

    public function handle(): void
    {
        $this->info('Shipping aguardando health-check...');

        app(EventConsumer::class)->consume(
            'infra.health.shipping',
            function ($event) {

                return [
                    'status' => 'ok',
                    'service' => 'ms-shipping',
                    'timestamp' => now()->toISOString()
                ];
            }
        );
    }
}
