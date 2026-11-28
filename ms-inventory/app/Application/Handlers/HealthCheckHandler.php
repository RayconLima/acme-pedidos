<?php

namespace App\Application\Handlers;

class HealthCheckHandler
{
    public function handle(array $payload): array
    {
        return [
            'status' => 'healthy',
            'service' => 'ms-inventory',
            'timestamp' => now()->toISOString(),
            'original_payload' => $payload
        ];
    }
}
