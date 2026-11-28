<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Infrastructure\Messaging\RpcClient;

class HealthOrders extends Command
{
    protected $signature = 'health:orders';
    protected $description = 'Verifica saúde do ms-orders';

    public function handle(): void
    {
        $this->info('Verificando ms-orders...');

        $rpc = app(RpcClient::class);

        $response = $rpc->call(
            'infra.health.orders',
            [
                'origin' => 'ms-inventory',
                'timestamp' => now()->toISOString(),
            ]
        );

        if ($response) {
            $this->info('Resposta: ' . json_encode($response));
        } else {
            $this->error('Sem resposta.');
        }
    }
}
