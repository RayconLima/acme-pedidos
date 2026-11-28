<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class OutboxEventsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        \DB::table('outbox_events')->insert([
            [
                'id' => (string) \Str::uuid(),
                'event_type' => 'PedidoCriado',
                'payload' => json_encode([
                    'pedido_id'   => (string) \Str::uuid(),
                    'cliente_id'  => (string) \Str::uuid(),
                    'valor_total' => 199.90,
                    'itens' => [
                        [
                            'id_product' => (string) \Str::uuid(),
                            'quantity'   => 2,
                            'price'      => 99.95,
                        ],
                    ],
                    'ocorrido_em' => now()->toISOString(),
                ]),
                'published_at' => null,
                'created_at'   => now(),
                'updated_at'   => now(),
            ],
        ]);
    }
}
