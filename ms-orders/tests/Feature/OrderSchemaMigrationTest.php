<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderSchemaMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::connection('sqlite')->create('orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('client_id')->nullable();
            $table->string('status');
            $table->decimal('total_amount', 10, 2);
            $table->timestamps();
        });

        Schema::connection('sqlite')->create('order_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('order_id');
            $table->uuid('product_id');
            $table->integer('quantity');
            $table->decimal('unit_price', 10, 2);
            $table->timestamps();
        });

        DB::table('orders')->insert([
            [
                'id' => 'c0a80101-0000-4000-8000-000000000001',
                'client_id' => null,
                'status' => 'CREATED',
                'total_amount' => '10.00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 'c0a80101-0000-4000-8000-000000000002',
                'client_id' => null,
                'status' => 'CREATED',
                'total_amount' => '20.00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function test_migration_backfills_unique_public_references_for_existing_orders(): void
    {
        $migration = require database_path('migrations/2026_12_28_000000_add_order_reference_and_product_name.php');
        $migration->up();

        $references = DB::table('orders')->orderBy('id')->pluck('reference');

        $this->assertCount(2, $references);
        $this->assertSame(2, $references->unique()->count());
        foreach ($references as $reference) {
            $this->assertMatchesRegularExpression('/^AC-[0-9A-HJKMNP-TV-Z]{26}$/', $reference);
        }
        $this->assertContains('product_name', Schema::getColumnListing('order_items'));
    }
}
