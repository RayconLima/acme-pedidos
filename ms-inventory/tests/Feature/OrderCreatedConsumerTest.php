<?php

namespace Tests\Feature;

use Acme\EventContracts\Events\PedidoCriado;
use Acme\EventContracts\Processing\IdempotentEventProcessor;
use App\Application\Handlers\OrderCreatedHandler;
use App\Models\OrderReservation;
use App\Models\StockItem;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderCreatedConsumerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::connection('sqlite')->create('processed_events', function (Blueprint $table): void {
            $table->uuid('event_id')->primary();
            $table->string('event_type');
            $table->timestamp('occurred_at');
            $table->timestamp('processed_at');
        });

        Schema::connection('sqlite')->create('stock_items', function (Blueprint $table): void {
            $table->id();
            $table->uuid('id_product')->unique();
            $table->decimal('quantity_available', 12, 2);
            $table->decimal('quantity_reserved', 12, 2);
            $table->timestamps();
        });

        Schema::connection('sqlite')->create('order_reservations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('event_id')->unique();
            $table->uuid('order_id')->unique();
            $table->string('status', 20);
            $table->text('message')->nullable();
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

    public function test_duplicate_order_event_reserves_stock_only_once(): void
    {
        StockItem::create([
            'id_product' => 'c0a80101-0000-4000-8000-000000000002',
            'quantity_available' => 10,
            'quantity_reserved' => 0,
        ]);

        $event = $this->orderEvent();
        $processor = app(IdempotentEventProcessor::class);
        $handler = app(OrderCreatedHandler::class);
        $process = fn () => $processor->process($event, fn (array $message) => $handler->handle($message));

        $this->assertTrue($process());
        $this->assertFalse($process());

        $stock = StockItem::query()->sole();
        $this->assertEquals(8, $stock->quantity_available);
        $this->assertEquals(2, $stock->quantity_reserved);
        $this->assertSame('reserved', OrderReservation::query()->sole()->status);
        $this->assertDatabaseCount('processed_events', 1);
        $this->assertDatabaseCount('outbox_events', 1);
        $this->assertDatabaseHas('outbox_events', [
            'event_type' => 'pedido.servico.status.atualizado.v1',
        ]);

        $this->getJson('/api/orders/c0a80101-0000-4000-8000-000000000001/status')
            ->assertOk()
            ->assertJsonPath('data.service', 'inventory')
            ->assertJsonPath('data.state', 'completed')
            ->assertJsonPath('data.status', 'reserved');
    }

    public function test_insufficient_stock_is_recorded_without_partial_reservations(): void
    {
        StockItem::create([
            'id_product' => 'c0a80101-0000-4000-8000-000000000002',
            'quantity_available' => 5,
            'quantity_reserved' => 0,
        ]);
        StockItem::create([
            'id_product' => 'c0a80101-0000-4000-8000-000000000003',
            'quantity_available' => 0,
            'quantity_reserved' => 0,
        ]);

        $event = $this->orderEvent([
            [
                'product_id' => 'c0a80101-0000-4000-8000-000000000002',
                'quantity' => 2,
                'unit_price' => '10.00',
            ],
            [
                'product_id' => 'c0a80101-0000-4000-8000-000000000003',
                'quantity' => 1,
                'unit_price' => '10.00',
            ],
        ]);

        $this->assertTrue(app(IdempotentEventProcessor::class)->process(
            $event,
            fn (array $message) => app(OrderCreatedHandler::class)->handle($message)
        ));

        $firstStock = StockItem::query()->where('id_product', 'c0a80101-0000-4000-8000-000000000002')->sole();
        $this->assertEquals(5, $firstStock->quantity_available);
        $this->assertEquals(0, $firstStock->quantity_reserved);
        $reservation = OrderReservation::query()->sole();
        $this->assertSame('rejected', $reservation->status);
        $this->assertStringContainsString('Estoque insuficiente', $reservation->message);
        $this->assertDatabaseCount('processed_events', 1);
        $this->assertDatabaseCount('outbox_events', 1);
        $this->getJson('/api/orders/c0a80101-0000-4000-8000-000000000001/status')
            ->assertOk()
            ->assertJsonPath('data.state', 'failed')
            ->assertJsonPath('data.status', 'rejected');
    }

    public function test_cancellation_releases_reserved_stock_and_records_status(): void
    {
        StockItem::create([
            'id_product' => 'c0a80101-0000-4000-8000-000000000002',
            'quantity_available' => 8,
            'quantity_reserved' => 2,
        ]);
        OrderReservation::create([
            'id' => 'c0a80101-0000-4000-8000-000000000030',
            'event_id' => 'c0a80101-0000-4000-8000-000000000010',
            'order_id' => 'c0a80101-0000-4000-8000-000000000001',
            'status' => 'reserved',
        ]);

        $event = $this->cancellationEvent();
        $handler = app(\App\Application\Handlers\OrderCancelledHandler::class);
        app(IdempotentEventProcessor::class)->process(
            $event,
            fn (array $message) => $handler->handle($message)
        );

        $stock = StockItem::query()->sole();
        $this->assertEquals(10, $stock->quantity_available);
        $this->assertEquals(0, $stock->quantity_reserved);
        $this->assertSame('cancelled', OrderReservation::query()->sole()->status);
        $this->assertDatabaseHas('outbox_events', [
            'event_type' => 'pedido.servico.status.atualizado.v1',
        ]);
    }

    public function test_late_order_event_does_not_reserve_stock_after_cancellation(): void
    {
        StockItem::create([
            'id_product' => 'c0a80101-0000-4000-8000-000000000002',
            'quantity_available' => 10,
            'quantity_reserved' => 0,
        ]);

        $processor = app(IdempotentEventProcessor::class);
        $cancelledHandler = app(\App\Application\Handlers\OrderCancelledHandler::class);
        $processor->process(
            $this->cancellationEvent(),
            fn (array $message) => $cancelledHandler->handle($message)
        );
        $processor->process(
            $this->orderEvent(),
            fn (array $message) => app(OrderCreatedHandler::class)->handle($message)
        );

        $stock = StockItem::query()->sole();
        $this->assertEquals(10, $stock->quantity_available);
        $this->assertEquals(0, $stock->quantity_reserved);
        $this->assertSame('cancelled', OrderReservation::query()->sole()->status);
        $this->assertDatabaseCount('outbox_events', 2);
    }

    public function test_failed_stock_compensation_is_reported_without_partial_release(): void
    {
        StockItem::create([
            'id_product' => 'c0a80101-0000-4000-8000-000000000002',
            'quantity_available' => 9,
            'quantity_reserved' => 1,
        ]);
        OrderReservation::create([
            'id' => 'c0a80101-0000-4000-8000-000000000030',
            'event_id' => 'c0a80101-0000-4000-8000-000000000010',
            'order_id' => 'c0a80101-0000-4000-8000-000000000001',
            'status' => 'reserved',
        ]);

        $handler = app(\App\Application\Handlers\OrderCancelledHandler::class);
        $handler->handle($this->cancellationEvent());

        $stock = StockItem::query()->sole();
        $this->assertEquals(9, $stock->quantity_available);
        $this->assertEquals(1, $stock->quantity_reserved);
        $this->assertSame('compensation_failed', OrderReservation::query()->sole()->status);
        $this->assertDatabaseHas('outbox_events', [
            'event_type' => 'pedido.servico.status.atualizado.v1',
            'payload->payload->status' => 'compensation_failed',
        ]);
    }

    public function test_status_endpoint_reports_pending_before_inventory_processes_the_order(): void
    {
        $this->getJson('/api/orders/c0a80101-0000-4000-8000-000000000001/status')
            ->assertOk()
            ->assertJsonPath('data.service', 'inventory')
            ->assertJsonPath('data.state', 'pending')
            ->assertJsonPath('data.status', 'waiting');
    }

    private function orderEvent(?array $items = null): array
    {
        return [
            'event_id' => 'c0a80101-0000-4000-8000-000000000010',
            'event_type' => PedidoCriado::EVENT_TYPE,
            'correlation_id' => 'c0a80101-0000-4000-8000-000000000011',
            'source' => 'ms-orders',
            'target' => '*',
            'occurred_at' => '2026-12-25T17:00:00+00:00',
            'payload' => [
                'pedido_id' => 'c0a80101-0000-4000-8000-000000000001',
                'cliente_id' => 'c0a80101-0000-4000-8000-000000000004',
                'valor_total' => 20.00,
                'itens' => $items ?? [
                    [
                        'product_id' => 'c0a80101-0000-4000-8000-000000000002',
                        'quantity' => 2,
                        'unit_price' => '10.00',
                    ],
                ],
            ],
        ];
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
                'pedido_id' => 'c0a80101-0000-4000-8000-000000000001',
                'cliente_id' => 'c0a80101-0000-4000-8000-000000000004',
                'valor_total' => 20.00,
                'itens' => [[
                    'product_id' => 'c0a80101-0000-4000-8000-000000000002',
                    'quantity' => 2,
                ]],
                'motivo' => 'Cancelamento solicitado.',
            ],
        ];
    }
}
