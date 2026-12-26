<?php

namespace Tests\Feature;

use App\Infrastructure\Messaging\RabbitMqEventPublisher;
use App\Models\OutboxEvent;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class PublishOutboxEventsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::connection('sqlite')->create('outbox_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('aggregate_id');
            $table->string('event_type');
            $table->json('payload');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
    }

    public function test_marks_events_published_after_the_publisher_returns_successfully(): void
    {
        $event = OutboxEvent::create([
            'id' => 'c0a80101-0000-4000-8000-000000000010',
            'aggregate_id' => 'c0a80101-0000-4000-8000-000000000001',
            'event_type' => 'pedido.criado.v1',
            'payload' => ['event_id' => 'c0a80101-0000-4000-8000-000000000010'],
        ]);

        $publisher = Mockery::mock(RabbitMqEventPublisher::class);
        $publisher->shouldReceive('publish')
            ->once()
            ->with(Mockery::on(fn (array $events) => count($events) === 1 && $events[0]->is($event)));
        $this->app->instance(RabbitMqEventPublisher::class, $publisher);

        $this->artisan('app:publish-outbox-events')->assertSuccessful();

        $this->assertNotNull($event->fresh()->published_at);
    }

    public function test_leaves_events_pending_when_publishing_fails(): void
    {
        $event = OutboxEvent::create([
            'id' => 'c0a80101-0000-4000-8000-000000000010',
            'aggregate_id' => 'c0a80101-0000-4000-8000-000000000001',
            'event_type' => 'pedido.criado.v1',
            'payload' => ['event_id' => 'c0a80101-0000-4000-8000-000000000010'],
        ]);

        $publisher = Mockery::mock(RabbitMqEventPublisher::class);
        $publisher->shouldReceive('publish')->once()->andThrow(new \RuntimeException('broker unavailable'));
        $this->app->instance(RabbitMqEventPublisher::class, $publisher);

        try {
            $this->artisan('app:publish-outbox-events');
            $this->fail('The publishing exception should be surfaced.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('broker unavailable', $exception->getMessage());
        }

        $this->assertNull($event->fresh()->published_at);
    }
}
