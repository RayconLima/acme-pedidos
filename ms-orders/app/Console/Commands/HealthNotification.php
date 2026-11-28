<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Infrastructure\Messaging\RpcClient;

class HealthNotification extends Command
{
    protected $signature = 'health:notification';
    protected $description = 'Verifica saúde do ms-notification';

    public function handle(): void
    {
        $this->info('Verificando ms-notification...');

        $rpc = app(RpcClient::class);

        $response = $rpc->call(
            'infra.health.notification',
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
