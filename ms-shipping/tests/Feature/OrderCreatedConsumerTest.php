<?php

namespace Tests\Feature;

use Acme\EventContracts\Events\PedidoCriado;
use App\Application\Handlers\OrderCreatedHandler;
use App\Models\Shipment;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderCreatedConsumerTest extends TestCase
{
    private const ORDER_ID = 'c0a80101-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::connection('sqlite')->create('shipments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('event_id')->unique();
            $table->uuid('order_id')->unique();
            $table->string('status', 30);
            $table->timestamps();
        });
    }

    public function test_status_is_pending_until_the_order_event_creates_a_shipment(): void
    {
        $this->getJson('/api/orders/'.self::ORDER_ID.'/status')
            ->assertOk()
            ->assertJsonPath('data.service', 'shipping')
            ->assertJsonPath('data.state', 'pending')
            ->assertJsonPath('data.status', 'waiting');

        $event = [
            'event_id' => 'c0a80101-0000-4000-8000-000000000010',
            'event_type' => PedidoCriado::EVENT_TYPE,
            'occurred_at' => '2026-12-25T17:00:00+00:00',
            'payload' => [
                'pedido_id' => self::ORDER_ID,
                'cliente_id' => 'c0a80101-0000-4000-8000-000000000004',
                'itens' => [[
                    'product_id' => 'c0a80101-0000-4000-8000-000000000002',
                    'quantity' => 1,
                    'unit_price' => '10.00',
                ]],
            ],
        ];

        app(OrderCreatedHandler::class)->handle($event);
        $this->assertSame('awaiting_dispatch', Shipment::query()->sole()->status);

        $this->getJson('/api/orders/'.self::ORDER_ID.'/status')
            ->assertOk()
            ->assertJsonPath('data.service', 'shipping')
            ->assertJsonPath('data.state', 'pending')
            ->assertJsonPath('data.status', 'awaiting_dispatch');
        $this->assertDatabaseCount('shipments', 1);
    }
}
