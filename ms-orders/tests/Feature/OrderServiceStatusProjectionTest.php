<?php

namespace Tests\Feature;

use Acme\EventContracts\Events\OrderServiceStatusUpdated;
use Acme\EventContracts\Processing\IdempotentEventProcessor;
use App\Application\Handlers\OrderServiceStatusUpdatedHandler;
use App\Models\Order;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderServiceStatusProjectionTest extends TestCase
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

        Schema::connection('sqlite')->create('orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('status');
            $table->decimal('total_amount', 10, 2);
            $table->timestamps();
        });

        Schema::connection('sqlite')->create('order_service_statuses', function (Blueprint $table): void {
            $table->id();
            $table->uuid('order_id');
            $table->string('service', 40);
            $table->uuid('event_id');
            $table->uuid('source_event_id');
            $table->string('state', 20);
            $table->string('status', 40);
            $table->text('message');
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->unique(['order_id', 'service']);
        });

        Schema::connection('sqlite')->create('processed_events', function (Blueprint $table): void {
            $table->uuid('event_id')->primary();
            $table->string('event_type');
            $table->timestamp('occurred_at');
            $table->timestamp('processed_at');
        });

        Order::create([
            'id' => self::ORDER_ID,
            'status' => 'CREATED',
            'total_amount' => 50,
        ]);
    }

    public function test_order_completes_when_required_services_finish_and_notification_is_non_blocking(): void
    {
        $processor = app(IdempotentEventProcessor::class);
        $handler = app(OrderServiceStatusUpdatedHandler::class);

        foreach ([
            ['inventory', 'completed', 'reserved'],
            ['invoicing', 'completed', 'issued'],
            ['shipping', 'completed', 'awaiting_dispatch'],
            ['notification', 'pending', 'queued'],
        ] as $index => [$service, $state, $status]) {
            $event = $this->statusEvent(
                sprintf('c0a80101-0000-4000-8000-%012d', $index + 10),
                $service,
                $state,
                $status,
                sprintf('2026-12-25T17:00:%02d+00:00', $index)
            );

            $processor->process($event, fn (array $message) => $handler->handle($message));
        }

        $this->assertSame('COMPLETED', Order::findOrFail(self::ORDER_ID)->status);

        $duplicate = $this->statusEvent(
            'c0a80101-0000-4000-8000-000000000020',
            'shipping',
            'completed',
            'awaiting_dispatch',
            '2026-12-25T17:00:02+00:00'
        );
        $this->assertTrue($processor->process($duplicate, fn (array $message) => $handler->handle($message)));
        $this->assertFalse($processor->process($duplicate, fn (array $message) => $handler->handle($message)));
        $this->assertSame('COMPLETED', Order::findOrFail(self::ORDER_ID)->status);
    }

    public function test_late_status_event_cannot_regress_a_shipping_transition(): void
    {
        $handler = app(OrderServiceStatusUpdatedHandler::class);
        $handler->handle($this->statusEvent(
            'c0a80101-0000-4000-8000-000000000010',
            'shipping',
            'completed',
            'shipped',
            '2026-12-25T17:00:02+00:00'
        ));
        $handler->handle($this->statusEvent(
            'c0a80101-0000-4000-8000-000000000011',
            'shipping',
            'completed',
            'awaiting_dispatch',
            '2026-12-25T17:00:01+00:00'
        ));

        $this->assertDatabaseHas('order_service_statuses', [
            'order_id' => self::ORDER_ID,
            'service' => 'shipping',
            'status' => 'shipped',
        ]);
    }

    public function test_failed_required_service_fails_order_and_cancellation_waits_for_compensation(): void
    {
        $handler = app(OrderServiceStatusUpdatedHandler::class);

        $handler->handle($this->statusEvent(
            'c0a80101-0000-4000-8000-000000000010',
            'inventory',
            'failed',
            'rejected',
            '2026-12-25T17:00:00+00:00'
        ));
        $this->assertSame('FAILED', Order::findOrFail(self::ORDER_ID)->status);

        $order = Order::findOrFail(self::ORDER_ID);
        $order->status = 'CANCELLING';
        $order->save();

        $handler->handle($this->statusEvent(
            'c0a80101-0000-4000-8000-000000000011',
            'inventory',
            'cancelled',
            'cancelled',
            '2026-12-25T17:00:01+00:00'
        ));
        $handler->handle($this->statusEvent(
            'c0a80101-0000-4000-8000-000000000012',
            'invoicing',
            'cancelled',
            'cancelled',
            '2026-12-25T17:00:02+00:00'
        ));
        $this->assertSame('CANCELLING', Order::findOrFail(self::ORDER_ID)->status);

        $handler->handle($this->statusEvent(
            'c0a80101-0000-4000-8000-000000000013',
            'shipping',
            'cancelled',
            'cancelled',
            '2026-12-25T17:00:03+00:00'
        ));

        $this->assertSame('CANCELLED', Order::findOrFail(self::ORDER_ID)->status);
    }

    public function test_failed_compensation_marks_order_for_manual_reconciliation(): void
    {
        $order = Order::findOrFail(self::ORDER_ID);
        $order->status = 'CANCELLING';
        $order->save();

        $handler = app(OrderServiceStatusUpdatedHandler::class);
        $handler->handle($this->statusEvent(
            'c0a80101-0000-4000-8000-000000000010',
            'inventory',
            'failed',
            'compensation_failed',
            '2026-12-25T17:00:00+00:00'
        ));

        $this->assertSame('CANCELLATION_FAILED', Order::findOrFail(self::ORDER_ID)->status);
    }

    private function statusEvent(
        string $eventId,
        string $service,
        string $state,
        string $status,
        string $occurredAt
    ): array {
        $event = new OrderServiceStatusUpdated(
            eventId: $eventId,
            correlationId: self::ORDER_ID,
            source: 'ms-'.$service,
            occurredAt: $occurredAt,
            orderId: self::ORDER_ID,
            service: $service,
            state: $state,
            status: $status,
            message: 'Status de teste.',
            originEventId: 'c0a80101-0000-4000-8000-000000000020'
        );

        return $event->toArray();
    }
}
