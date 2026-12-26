<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OutboxEvent;
use App\Models\Client;

class OrderOutboxSeeder extends Seeder
{
    public function run(): void
    {
        \DB::transaction(function () {
            $order_id = (string) \Str::uuid();

            $items = [
                [
                    'product_id' => (string) \Str::uuid(),
                    'quantity' => 2,
                    'unit_price' => 50.00,
                ],
                [
                    'product_id' => (string) \Str::uuid(),
                    'quantity' => 1,
                    'unit_price' => 30.00,
                ],
            ];

            $total = collect($items)
                ->sum(fn ($item) => $item['quantity'] * $item['unit_price']);

            $order = Order::create([
                'id' => $order_id,
                'client_id' => Client::query()->orderBy('name')->value('id'),
                'status' => 'CREATED',
                'total_amount' => $total,
            ]);

            foreach ($items as $item) {
                OrderItem::create([
                    'id' => (string) \Str::uuid(),
                    'order_id' => $order_id,
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                ]);
            }

            OutboxEvent::create([
                'id' => (string) \Str::uuid(),
                'aggregate_id' => $order_id,
                'event_type' => 'OrderCreated',
                'payload' => [
                    'order_id' => $order_id,
                    'items' => $items,
                ],
                'published_at' => null,
            ]);
        });
    }
}