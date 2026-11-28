<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Infrastructure\Messaging\RpcClient;

class HealthInvoicing extends Command
{
    protected $signature = 'health:invoicing';
    protected $description = 'Verifica saúde do ms-invoicing';

    public function handle(): void
    {
        $this->info('Verificando ms-invoicing...');

        $rpc = app(RpcClient::class);

        $response = $rpc->call(
            'infra.health.invoicing',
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
