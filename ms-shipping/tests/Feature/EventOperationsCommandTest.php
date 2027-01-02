<?php

namespace Tests\Feature;

use Acme\EventContracts\Processing\Exceptions\NoRouteException;
use App\Infrastructure\Messaging\RabbitMqEventPublisher;
use App\Models\DeadLetterEvent;
use App\Models\OutboxEvent;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PhpAmqpLib\Wire\AMQPTable;
use Tests\TestCase;

class EventOperationsCommandTest extends TestCase
{
    private const EVENT_ID = 'c0a80101-0000-4000-8000-000000000010';

    private const FAILURE_ID = 'c0a80101-0000-4000-8000-000000000011';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::connection('sqlite')->create('dead_letter_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('event_id')->index();
            $table->string('event_type')->nullable();
            $table->string('source_queue');
            $table->string('exchange');
            $table->string('routing_key');
            $table->longText('body');
            $table->json('headers');
            $table->string('failure_type');
            $table->text('failure_reason');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('failed_at');
            $table->timestamp('replayed_at')->nullable();
            $table->timestamps();
            $table->index(['event_id', 'replayed_at']);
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

    public function test_inspect_reports_dead_letter_metadata_without_printing_the_payload(): void
    {
        DeadLetterEvent::create($this->deadLetterData());

        $this->artisan('app:events:inspect', ['eventId' => self::EVENT_ID])
            ->expectsOutput('Event ID: '.self::EVENT_ID)
            ->expectsOutput('Failure: permanent_handler (InvalidArgumentException)')
            ->assertSuccessful()
            ->doesntExpectOutput('sensitive-payload');
    }

    public function test_replay_confirms_publication_before_marking_the_dead_letter_as_replayed(): void
    {
        DeadLetterEvent::create($this->deadLetterData());
        $publisher = Mockery::mock(RabbitMqEventPublisher::class);
        $publisher->shouldReceive('republish')
            ->once()
            ->with(
                $this->deadLetterData()['body'],
                'acme.events',
                'pedido.criado.v1',
                Mockery::on(function (array $properties): bool {
                    $headers = $properties['application_headers'];

                    return $headers instanceof AMQPTable
                        && $properties['message_id'] === self::EVENT_ID
                        && ! array_key_exists('x-retry-count', $headers->getNativeData())
                        && ! array_key_exists('x-death', $headers->getNativeData())
                        && ! array_key_exists('x-last-death-queue', $headers->getNativeData())
                        && $headers->getNativeData()['x-replay-of'] === self::FAILURE_ID;
                })
            );
        $this->app->instance(RabbitMqEventPublisher::class, $publisher);

        $this->artisan('app:events:replay', ['eventId' => self::EVENT_ID])
            ->expectsOutput('Replayed dead_letter event '.self::EVENT_ID.'.')
            ->assertSuccessful();

        $this->assertNotNull(DeadLetterEvent::query()->sole()->replayed_at);
    }

    public function test_failed_replay_keeps_the_dead_letter_available(): void
    {
        DeadLetterEvent::create($this->deadLetterData());
        $publisher = Mockery::mock(RabbitMqEventPublisher::class);
        $publisher->shouldReceive('republish')
            ->once()
            ->andThrow(new NoRouteException('No queue is bound.'));
        $this->app->instance(RabbitMqEventPublisher::class, $publisher);

        try {
            $this->artisan('app:events:replay', ['eventId' => self::EVENT_ID]);
            $this->fail('The no-route error should be surfaced.');
        } catch (NoRouteException) {
            $this->assertNull(DeadLetterEvent::query()->sole()->replayed_at);
        }
    }

    public function test_pending_outbox_event_can_be_republished_by_event_id(): void
    {
        $event = OutboxEvent::create([
            'id' => self::EVENT_ID,
            'aggregate_id' => 'c0a80101-0000-4000-8000-000000000001',
            'event_type' => 'pedido.criado.v1',
            'payload' => ['event_id' => self::EVENT_ID],
        ]);
        $publisher = Mockery::mock(RabbitMqEventPublisher::class);
        $publisher->shouldReceive('publish')
            ->once()
            ->with(Mockery::on(fn (array $events): bool => count($events) === 1 && $events[0]->is($event)));
        $this->app->instance(RabbitMqEventPublisher::class, $publisher);

        $this->artisan('app:events:replay', ['eventId' => self::EVENT_ID])->assertSuccessful();

        $this->assertNotNull($event->fresh()->published_at);
    }

    /**
     * @return array<string, mixed>
     */
    private function deadLetterData(): array
    {
        return [
            'id' => self::FAILURE_ID,
            'event_id' => self::EVENT_ID,
            'event_type' => 'pedido.criado.v1',
            'source_queue' => 'ms-shipping.orders.queue',
            'exchange' => 'acme.events',
            'routing_key' => 'pedido.criado.v1',
            'body' => '{"event_id":"'.self::EVENT_ID.'","payload":"sensitive-payload"}',
            'headers' => [
                'x-retry-count' => 3,
                'x-failure-record-id' => self::FAILURE_ID,
                'x-death' => [['queue' => 'ms-shipping.orders.queue']],
                'x-last-death-queue' => 'ms-shipping.orders.queue',
                'x-original-exchange' => 'acme.events',
                'x-original-routing-key' => 'pedido.criado.v1',
            ],
            'failure_type' => 'permanent_handler',
            'failure_reason' => 'InvalidArgumentException',
            'attempts' => 3,
            'failed_at' => now(),
        ];
    }
}
