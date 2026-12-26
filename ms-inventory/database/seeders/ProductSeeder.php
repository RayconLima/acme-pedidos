<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['name' => 'Teclado mecânico', 'sku' => 'SKU-DEMO-KEYBOARD', 'price_cents' => 28990, 'stock' => 18],
            ['name' => 'Fone sem fio', 'sku' => 'SKU-DEMO-HEADPHONES', 'price_cents' => 41990, 'stock' => 12],
            ['name' => 'Mouse ergonômico', 'sku' => 'SKU-DEMO-MOUSE', 'price_cents' => 17990, 'stock' => 32],
        ] as $definition) {
            $product = Product::firstOrCreate(
                ['sku' => $definition['sku']],
                [
                    'id' => (string) Str::uuid(),
                    'name' => $definition['name'],
                    'price_cents' => $definition['price_cents'],
                ]
            );

            if (!DB::table('stock_items')->where('id_product', $product->id)->exists()) {
                DB::table('stock_items')->insert([
                    'id_product' => $product->id,
                    'quantity_available' => $definition['stock'],
                    'quantity_reserved' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
}
