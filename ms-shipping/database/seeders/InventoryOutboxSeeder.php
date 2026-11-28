<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Models\Product;
use App\Models\StockItem;
use App\Models\OutboxEvent;

class InventoryOutboxSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {

            // 1. Produto
            $product = Product::create([
                'id'   => Str::uuid(),
                'sku'  => 'SKU-TEST-' . strtoupper(Str::random(6)),
                'name' => 'Produto Teste Estoque',
            ]);

            // 2. Estado do estoque
            StockItem::create([
                'id_product'         => $product->id,
                'quantity_available' => 10,
                'quantity_reserved'  => 5,
            ]);

            // 3. Evento Outbox (NÃO usar json_encode)
            OutboxEvent::create([
                'id'         => Str::uuid(),
                'event_type' => 'EstoqueReservado',
                'payload'    => [
                    'id_product'        => $product->id,
                    'quantity_reserved' => 5,
                ],
                'published_at' => null,
            ]);
        });
    }
}
