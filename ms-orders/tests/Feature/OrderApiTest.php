<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\OutboxEvent;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::connection('sqlite')->create('clients', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::connection('sqlite')->create('orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference')->unique();
            $table->uuid('client_id')->nullable();
            $table->string('status');
            $table->decimal('total_amount', 10, 2);
            $table->timestamps();
        });

        Schema::connection('sqlite')->create('order_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('order_id');
            $table->uuid('product_id');
            $table->string('product_name')->nullable();
            $table->integer('quantity');
            $table->decimal('unit_price', 10, 2);
            $table->timestamps();
        });

        Schema::connection('sqlite')->create('outbox_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('aggregate_id');
            $table->string('event_type');
            $table->json('payload');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Client::create([
            'id' => 'c0a80101-0000-4000-8000-000000000001',
            'name' => 'Maria Silva',
            'email' => 'maria@example.com',
            'is_active' => true,
        ]);
    }

    public function test_create_persists_order_items_and_contract_event(): void
    {
        $response = $this->postJson('/api/orders', [
            'client_id' => 'c0a80101-0000-4000-8000-000000000001',
            'items' => [
                [
                    'product_id' => 'c0a80101-0000-4000-8000-000000000002',
                    'product_name' => 'Teclado mecânico',
                    'quantity' => 2,
                    'unit_price' => '12.34',
                ],
                [
                    'product_id' => 'c0a80101-0000-4000-8000-000000000003',
                    'product_name' => 'Mouse ergonômico',
                    'quantity' => 1,
                    'unit_price' => '1.01',
                ],
            ],
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.status', 'CREATED')
            ->assertJsonPath('data.total_amount', '25.69')
            ->assertJsonPath('data.client.name', 'Maria Silva')
            ->assertJsonCount(2, 'data.items');

        $this->assertMatchesRegularExpression('/^AC-[0-9A-HJKMNP-TV-Z]{26}$/', $response->json('data.reference'));
        $response->assertJsonPath('data.items.0.product_name', 'Teclado mecânico');
        $orderId = $response->json('data.id');
        $event = OutboxEvent::query()->sole();

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'reference' => $response->json('data.reference'),
            'client_id' => 'c0a80101-0000-4000-8000-000000000001',
            'total_amount' => '25.69',
        ]);
        $this->assertDatabaseCount('order_items', 2);
        $this->assertSame('pedido.criado.v1', $event->event_type);
        $this->assertSame($orderId, $event->payload['payload']['pedido_id']);
        $this->assertSame(
            'c0a80101-0000-4000-8000-000000000001',
            $event->payload['payload']['cliente_id']
        );
        $this->assertSame(25.69, $event->payload['payload']['valor_total']);
        $this->assertArrayNotHasKey('product_name', $event->payload['payload']['itens'][0]);
        $this->assertNull($event->published_at);

        $this->getJson("/api/orders/{$orderId}")
            ->assertOk()
            ->assertJsonPath('data.id', $orderId)
            ->assertJsonPath('data.items.0.quantity', 2);

        $this->getJson('/api/orders')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_invalid_order_is_rejected_without_writing_order_or_outbox(): void
    {
        $this->postJson('/api/orders', [
            'client_id' => 'not-a-uuid',
            'items' => [],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['client_id', 'items']);

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('outbox_events', 0);
    }

    public function test_order_rejects_an_unknown_or_archived_client(): void
    {
        $payload = [
            'items' => [[
                'product_id' => 'c0a80101-0000-4000-8000-000000000002',
                'product_name' => 'Teclado',
                'quantity' => 1,
                'unit_price' => '12.34',
            ]],
        ];

        $this->postJson('/api/orders', [
            ...$payload,
            'client_id' => 'c0a80101-0000-4000-8000-000000000004',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['client_id']);

        Client::create([
            'id' => 'c0a80101-0000-4000-8000-000000000004',
            'name' => 'Cliente Arquivado',
            'email' => 'archived@example.com',
            'is_active' => false,
        ]);

        $this->postJson('/api/orders', [
            ...$payload,
            'client_id' => 'c0a80101-0000-4000-8000-000000000004',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['client_id']);

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('outbox_events', 0);
    }

    public function test_order_and_items_are_rolled_back_when_outbox_insert_fails(): void
    {
        DB::connection('sqlite')->unprepared(<<<'SQL'
            CREATE TRIGGER fail_outbox_insert
            BEFORE INSERT ON outbox_events
            BEGIN
                SELECT RAISE(ABORT, 'Simulated outbox insert failure');
            END;
        SQL);

        $this->postJson('/api/orders', [
            'client_id' => 'c0a80101-0000-4000-8000-000000000001',
            'items' => [
                [
                    'product_id' => 'c0a80101-0000-4000-8000-000000000002',
                    'product_name' => 'Teclado',
                    'quantity' => 1,
                    'unit_price' => '12.34',
                ],
            ],
        ])->assertStatus(500);

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertDatabaseCount('outbox_events', 0);
    }

    public function test_order_requires_a_product_name_snapshot(): void
    {
        $this->postJson('/api/orders', [
            'client_id' => 'c0a80101-0000-4000-8000-000000000001',
            'items' => [[
                'product_id' => 'c0a80101-0000-4000-8000-000000000002',
                'quantity' => 1,
                'unit_price' => '12.34',
            ]],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.product_name']);

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('outbox_events', 0);
    }

    public function test_order_search_matches_public_reference_client_or_product_snapshot(): void
    {
        $this->postJson('/api/orders', [
            'client_id' => 'c0a80101-0000-4000-8000-000000000001',
            'items' => [[
                'product_id' => 'c0a80101-0000-4000-8000-000000000002',
                'product_name' => 'Teclado mecânico',
                'quantity' => 1,
                'unit_price' => '12.34',
            ]],
        ])->assertCreated();

        $this->getJson('/api/orders?busca=teclado')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.items.0.product_name', 'Teclado mecânico');

        $this->getJson('/api/orders?busca=not-found')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);
    }
}
