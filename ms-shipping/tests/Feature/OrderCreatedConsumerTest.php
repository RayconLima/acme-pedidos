<?php

namespace Tests\Feature;

use Acme\EventContracts\Events\PedidoCriado;
use App\Application\Handlers\OrderCancelledHandler;
use App\Application\Handlers\OrderCreatedHandler;
use App\Infrastructure\Messaging\OrderStatusOutboxPublisher;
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
            $table->string('reference')->nullable();
            $table->string('status', 30);
            $table->timestamps();
        });

        Schema::connection('sqlite')->create('outbox_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('aggregate_id');
            $table->string('event_type');
            $table->json('payload');
            $table->timestamp('published_at')->nullable();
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
                'pedido_referencia' => 'AC-01JX9C4H9GV79X2J8MZ8D6WY0P',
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
        $this->assertSame('AC-01JX9C4H9GV79X2J8MZ8D6WY0P', Shipment::query()->sole()->reference);

        $this->getJson('/api/orders/'.self::ORDER_ID.'/status')
            ->assertOk()
            ->assertJsonPath('data.service', 'shipping')
            ->assertJsonPath('data.state', 'completed')
            ->assertJsonPath('data.status', 'awaiting_dispatch');
        $this->assertDatabaseCount('shipments', 1);
        $this->assertDatabaseHas('outbox_events', [
            'event_type' => 'pedido.servico.status.atualizado.v1',
        ]);
    }

    public function test_shipments_can_be_searched_by_reference_and_filtered_by_status(): void
    {
        Shipment::create([
            'id' => 'c0a80101-0000-4000-8000-000000000030',
            'event_id' => 'c0a80101-0000-4000-8000-000000000010',
            'order_id' => self::ORDER_ID,
            'reference' => 'AC-01JX9C4H9GV79X2J8MZ8D6WY0P',
            'status' => 'awaiting_dispatch',
        ]);
        Shipment::create([
            'id' => 'c0a80101-0000-4000-8000-000000000031',
            'event_id' => 'c0a80101-0000-4000-8000-000000000011',
            'order_id' => 'c0a80101-0000-4000-8000-000000000002',
            'reference' => 'AC-01JX9C4H9GV79X2J8MZ8D6WY01',
            'status' => 'shipped',
        ]);

        $this->getJson('/api/shipments?busca=AC-01JX9C4H9GV79X2J8MZ8D6WY0P&status=awaiting_dispatch')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reference', 'AC-01JX9C4H9GV79X2J8MZ8D6WY0P')
            ->assertJsonPath('data.0.status', 'awaiting_dispatch')
            ->assertJsonPath('meta.total', 1);
    }

    public function test_dispatch_advances_shipment_and_publishes_a_status_event(): void
    {
        Shipment::create([
            'id' => 'c0a80101-0000-4000-8000-000000000030',
            'event_id' => 'c0a80101-0000-4000-8000-000000000010',
            'order_id' => self::ORDER_ID,
            'status' => 'awaiting_dispatch',
        ]);

        $this->mock(OrderStatusOutboxPublisher::class)
            ->shouldReceive('publishPending')
            ->once()
            ->andReturn(1);

        $this->postJson('/api/orders/'.self::ORDER_ID.'/dispatch')
            ->assertOk()
            ->assertJsonPath('data.status', 'shipped');

        $this->assertDatabaseHas('shipments', [
            'order_id' => self::ORDER_ID,
            'status' => 'shipped',
        ]);
        $this->assertDatabaseHas('outbox_events', [
            'event_type' => 'pedido.servico.status.atualizado.v1',
        ]);
    }

    public function test_cancel_event_cancels_a_shipment_before_dispatch(): void
    {
        Shipment::create([
            'id' => 'c0a80101-0000-4000-8000-000000000030',
            'event_id' => 'c0a80101-0000-4000-8000-000000000010',
            'order_id' => self::ORDER_ID,
            'status' => 'awaiting_dispatch',
        ]);

        app(OrderCancelledHandler::class)->handle($this->cancellationEvent());

        $this->assertDatabaseHas('shipments', [
            'order_id' => self::ORDER_ID,
            'status' => 'cancelled',
        ]);
        $this->getJson('/api/orders/'.self::ORDER_ID.'/status')
            ->assertOk()
            ->assertJsonPath('data.state', 'cancelled');
    }

    public function test_cancel_event_before_order_event_prevents_shipment_creation(): void
    {
        app(OrderCancelledHandler::class)->handle($this->cancellationEvent());
        app(OrderCreatedHandler::class)->handle([
            'event_id' => 'c0a80101-0000-4000-8000-000000000021',
            'event_type' => PedidoCriado::EVENT_TYPE,
            'occurred_at' => '2026-12-25T17:00:00+00:00',
            'payload' => [
                'pedido_id' => self::ORDER_ID,
                'cliente_id' => 'c0a80101-0000-4000-8000-000000000004',
                'itens' => [],
            ],
        ]);

        $this->assertSame('cancelled', Shipment::query()->sole()->status);
        $this->assertDatabaseCount('outbox_events', 2);
    }

    private function cancellationEvent(): array
    {
        return [
            'event_id' => 'c0a80101-0000-4000-8000-000000000020',
            'event_type' => \Acme\EventContracts\Events\PedidoCancelado::EVENT_TYPE,
            'correlation_id' => 'c0a80101-0000-4000-8000-000000000011',
            'source' => 'ms-orders',
            'target' => '*',
            'occurred_at' => '2026-12-25T17:01:00+00:00',
            'payload' => [
                'pedido_id' => self::ORDER_ID,
                'cliente_id' => 'c0a80101-0000-4000-8000-000000000004',
                'valor_total' => 10.00,
                'itens' => [],
                'motivo' => 'Cancelamento de teste.',
            ],
        ];
    }
}
