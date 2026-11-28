<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Infrastructure\Messaging\RpcClient;

class HealthInventory extends Command
{
    protected $signature = 'health:inventory';
    protected $description = 'Verifica saúde do ms-inventory';

    public function handle(): void
    {
        $this->info('Verificando ms-orders...');

        $rpc = app(RpcClient::class);

        $response = $rpc->call(
            'infra.health.inventory',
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
