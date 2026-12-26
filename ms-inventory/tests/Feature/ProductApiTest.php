<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::connection('sqlite')->create('products', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('sku')->unique();
            $table->unsignedBigInteger('price_cents')->default(0);
            $table->timestamps();
        });

        Schema::connection('sqlite')->create('stock_items', function (Blueprint $table): void {
            $table->id();
            $table->uuid('id_product');
            $table->decimal('quantity_available', 12, 2);
            $table->decimal('quantity_reserved', 12, 2);
            $table->timestamps();
        });
    }

    public function test_create_stores_price_as_cents_and_initial_stock_and_list_sorts_by_name(): void
    {
        $this->postJson('/api/products', [
            'name' => ' Teclado ',
            'price' => '289.90',
            'stock' => 12,
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Teclado')
            ->assertJsonPath('data.price', '289.90')
            ->assertJsonPath('data.stock', 12);

        $this->postJson('/api/products', [
            'name' => 'Mouse',
            'price' => '17.99',
            'stock' => 4,
        ])->assertCreated();

        $this->assertDatabaseHas('products', [
            'name' => 'Teclado',
            'price_cents' => 28990,
        ]);
        $this->assertDatabaseCount('stock_items', 2);

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Mouse')
            ->assertJsonPath('data.1.name', 'Teclado')
            ->assertJsonPath('data.1.stock', 12);
    }

    public function test_invalid_price_is_rejected_without_creating_product_or_stock(): void
    {
        $this->postJson('/api/products', [
            'name' => 'Produto inválido',
            'price' => '12.345',
            'stock' => 3,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['price']);

        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('stock_items', 0);
    }
}
