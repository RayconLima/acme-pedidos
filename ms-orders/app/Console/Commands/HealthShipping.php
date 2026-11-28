<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Infrastructure\Messaging\RpcClient;

class HealthShipping extends Command
{
    protected $signature = 'health:shipping';
    protected $description = 'Verifica saúde do ms-shipping';

    public function handle(): void
    {
        $this->info('Verificando ms-shipping...');

        $rpc = app(RpcClient::class);

        $response = $rpc->call(
            'infra.health.shipping',
            [
                'origin' => 'ms-orders',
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
