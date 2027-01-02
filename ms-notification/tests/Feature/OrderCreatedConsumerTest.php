<?php

namespace Tests\Feature;

use Acme\EventContracts\Events\PedidoCriado;
use Acme\EventContracts\Processing\IdempotentEventProcessor;
use App\Application\Handlers\OrderCreatedHandler;
use App\Models\OrderNotification;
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

        Schema::connection('sqlite')->create('order_notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('event_id')->unique();
            $table->uuid('order_id')->unique();
            $table->uuid('client_id');
            $table->string('status', 20);
            $table->json('payload');
            $table->timestamp('read_at')->nullable();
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

    public function test_duplicate_order_event_creates_one_pending_notification(): void
    {
        $event = $this->orderEvent();
        $processor = app(IdempotentEventProcessor::class);
        $handler = app(OrderCreatedHandler::class);
        $process = fn () => $processor->process($event, fn (array $message) => $handler->handle($message));

        $this->assertTrue($process());
        $this->assertFalse($process());

        $notification = OrderNotification::query()->sole();
        $this->assertSame($event['payload']['pedido_id'], $notification->order_id);
        $this->assertSame('pending', $notification->status);
        $this->assertSame('order_created', $notification->payload['type']);
        $this->assertDatabaseCount('processed_events', 1);
        $this->assertDatabaseCount('outbox_events', 1);

        $this->getJson('/api/orders/'.$notification->order_id.'/status')
            ->assertOk()
            ->assertJsonPath('data.service', 'notification')
            ->assertJsonPath('data.state', 'pending')
            ->assertJsonPath('data.status', 'queued');
    }

    public function test_cancellation_before_order_processing_prevents_notification_queueing(): void
    {
        app(\App\Application\Handlers\OrderCancelledHandler::class)->handle($this->cancellationEvent());
        app(OrderCreatedHandler::class)->handle($this->orderEvent());

        $notification = OrderNotification::query()->sole();
        $this->assertSame('cancelled', $notification->status);
        $this->assertDatabaseCount('outbox_events', 2);

        $this->getJson('/api/orders/'.$notification->order_id.'/status')
            ->assertOk()
            ->assertJsonPath('data.state', 'cancelled')
            ->assertJsonPath('data.status', 'cancelled');
    }

    public function test_cancelling_an_existing_order_updates_its_notification_type(): void
    {
        app(OrderCreatedHandler::class)->handle($this->orderEvent());
        app(\App\Application\Handlers\OrderCancelledHandler::class)->handle($this->cancellationEvent());

        $notification = OrderNotification::query()->sole();

        $this->assertSame('cancelled', $notification->status);
        $this->assertSame('order_cancelled', $notification->payload['type']);
    }

    private function orderEvent(): array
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
                'valor_total' => 25.69,
                'itens' => [
                    [
                        'product_id' => 'c0a80101-0000-4000-8000-000000000002',
                        'quantity' => 2,
                        'unit_price' => '12.34',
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
                'valor_total' => 25.69,
                'itens' => [[
                    'product_id' => 'c0a80101-0000-4000-8000-000000000002',
                    'quantity' => 2,
                ]],
                'motivo' => 'Cancelamento de teste.',
            ],
        ];
    }
}
