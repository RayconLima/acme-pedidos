<?php

namespace Tests\Feature;

use Acme\EventContracts\Events\OrderServiceStatusUpdated;
use App\Infrastructure\Messaging\OrderStatusOutboxPublisher;
use App\Infrastructure\Messaging\RabbitMqEventPublisher;
use App\Models\OutboxEvent;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class OrderStatusOutboxPublisherTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::connection('sqlite')->create('outbox_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('aggregate_id');
            $table->string('event_type');
            $table->json('payload');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
    }

    public function test_only_unpublished_status_events_are_marked_after_broker_confirmation(): void
    {
        $this->createOutboxEvent('c0a80101-0000-4000-8000-000000000001', OrderServiceStatusUpdated::EVENT_TYPE);
        $this->createOutboxEvent('c0a80101-0000-4000-8000-000000000002', 'pedido.criado.v1');
        $this->createOutboxEvent(
            'c0a80101-0000-4000-8000-000000000003',
            OrderServiceStatusUpdated::EVENT_TYPE,
            now()
        );

        $this->mock(RabbitMqEventPublisher::class)
            ->shouldReceive('publish')
            ->once()
            ->with(\Mockery::on(static fn (array $events): bool => count($events) === 1
                && $events[0]->id === 'c0a80101-0000-4000-8000-000000000001'));

        $this->assertSame(1, app(OrderStatusOutboxPublisher::class)->publishPending());
        $this->assertDatabaseHas('outbox_events', [
            'id' => 'c0a80101-0000-4000-8000-000000000001',
        ]);
        $this->assertNotNull(OutboxEvent::find('c0a80101-0000-4000-8000-000000000001')->published_at);
        $this->assertNull(OutboxEvent::find('c0a80101-0000-4000-8000-000000000002')->published_at);
    }

    public function test_broker_failure_keeps_status_event_pending(): void
    {
        $eventId = 'c0a80101-0000-4000-8000-000000000001';
        $this->createOutboxEvent($eventId, OrderServiceStatusUpdated::EVENT_TYPE);

        $this->mock(RabbitMqEventPublisher::class)
            ->shouldReceive('publish')
            ->once()
            ->andThrow(new RuntimeException('Broker unavailable.'));

        try {
            app(OrderStatusOutboxPublisher::class)->publishPending();
            $this->fail('Expected broker failure to be surfaced.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Broker unavailable.', $exception->getMessage());
        }

        $this->assertNull(OutboxEvent::find($eventId)->published_at);
    }

    private function createOutboxEvent(string $id, string $eventType, mixed $publishedAt = null): void
    {
        OutboxEvent::create([
            'id' => $id,
            'aggregate_id' => 'c0a80101-0000-4000-8000-000000000010',
            'event_type' => $eventType,
            'payload' => ['event_id' => $id],
            'published_at' => $publishedAt,
        ]);
    }
}
