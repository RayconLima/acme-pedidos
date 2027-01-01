<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Order;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderTrackingApiTest extends TestCase
{
    private const ORDER_ID = 'c0a80101-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'services.order_tracking.services' => [
                'inventory' => 'http://inventory.test',
                'shipping' => 'http://shipping.test',
                'invoicing' => 'http://invoicing.test',
                'notification' => 'http://notification.test',
            ],
        ]);
        DB::purge('sqlite');

        Schema::connection('sqlite')->create('clients', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::connection('sqlite')->create('orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('reference')->nullable()->unique();
            $table->uuid('client_id')->nullable();
            $table->string('status');
            $table->decimal('total_amount', 10, 2);
            $table->timestamps();
        });

        Client::create([
            'id' => 'c0a80101-0000-4000-8000-000000000004',
            'name' => 'Maria Silva',
            'email' => 'maria@example.com',
            'is_active' => true,
        ]);

        Schema::connection('sqlite')->create('order_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('order_id');
            $table->uuid('product_id');
            $table->string('product_name')->nullable();
            $table->integer('quantity');
            $table->decimal('unit_price', 10, 2);
            $table->timestamps();
        });
    }

    public function test_tracking_aggregates_service_statuses_for_an_existing_order(): void
    {
        Order::create([
            'id' => self::ORDER_ID,
            'client_id' => 'c0a80101-0000-4000-8000-000000000004',
            'status' => 'CREATED',
            'total_amount' => '25.69',
        ]);

        Http::fake([
            'http://inventory.test/*' => Http::response(['data' => $this->serviceStatus('inventory', 'completed', 'reserved')]),
            'http://shipping.test/*' => Http::response(['data' => $this->serviceStatus('shipping', 'pending', 'awaiting_dispatch')]),
            'http://invoicing.test/*' => Http::response(['data' => $this->serviceStatus('invoicing', 'completed', 'issued')]),
            'http://notification.test/*' => Http::response(['data' => $this->serviceStatus('notification', 'pending', 'queued')]),
        ]);

        $this->getJson('/api/orders/'.self::ORDER_ID.'/tracking')
            ->assertOk()
            ->assertJsonPath('data.order.id', self::ORDER_ID)
            ->assertJsonPath('data.services.inventory.state', 'completed')
            ->assertJsonPath('data.services.shipping.status', 'awaiting_dispatch')
            ->assertJsonPath('data.services.invoicing.status', 'issued')
            ->assertJsonPath('data.services.notification.state', 'pending')
            ->assertJsonPath('data.overall_status', 'CREATED')
            ->assertJsonPath('data.order.status', 'CREATED');

        Http::assertSentCount(4);
        $this->assertDatabaseHas('orders', ['id' => self::ORDER_ID, 'status' => 'CREATED']);
    }

    public function test_unavailable_service_is_reported_without_hiding_other_service_statuses(): void
    {
        Order::create([
            'id' => self::ORDER_ID,
            'client_id' => 'c0a80101-0000-4000-8000-000000000004',
            'status' => 'CREATED',
            'total_amount' => '25.69',
        ]);

        Http::fake([
            'http://inventory.test/*' => Http::response([], 503),
            '*' => Http::response(['data' => $this->serviceStatus('shipping', 'pending', 'waiting')]),
        ]);

        $this->getJson('/api/orders/'.self::ORDER_ID.'/tracking')
            ->assertOk()
            ->assertJsonPath('data.services.inventory.state', 'unavailable')
            ->assertJsonPath('data.services.inventory.service', 'inventory')
            ->assertJsonPath('data.services.shipping.state', 'pending')
            ->assertJsonPath('data.overall_status', 'CREATED')
            ->assertJsonPath('data.order.status', 'CREATED');
    }

    public function test_tracking_does_not_persist_aggregated_status_from_live_service_reads(): void
    {
        Order::create([
            'id' => self::ORDER_ID,
            'client_id' => 'c0a80101-0000-4000-8000-000000000004',
            'status' => 'CREATED',
            'total_amount' => '25.69',
        ]);

        Http::fake([
            'http://inventory.test/*' => Http::response(['data' => $this->serviceStatus('inventory', 'completed', 'done')]),
            'http://shipping.test/*' => Http::response(['data' => $this->serviceStatus('shipping', 'completed', 'done')]),
            'http://invoicing.test/*' => Http::response(['data' => $this->serviceStatus('invoicing', 'completed', 'done')]),
            'http://notification.test/*' => Http::response(['data' => $this->serviceStatus('notification', 'completed', 'done')]),
        ]);

        $this->getJson('/api/orders/'.self::ORDER_ID.'/tracking')
            ->assertOk()
            ->assertJsonPath('data.overall_status', 'CREATED')
            ->assertJsonPath('data.order.status', 'CREATED');

        $this->assertDatabaseHas('orders', ['id' => self::ORDER_ID, 'status' => 'CREATED']);
    }

    public function test_tracking_reports_created_while_all_services_are_pending(): void
    {
        Order::create([
            'id' => self::ORDER_ID,
            'client_id' => 'c0a80101-0000-4000-8000-000000000004',
            'status' => 'CREATED',
            'total_amount' => '25.69',
        ]);

        Http::fake([
            'http://inventory.test/*' => Http::response(['data' => $this->serviceStatus('inventory', 'pending', 'waiting')]),
            'http://shipping.test/*' => Http::response(['data' => $this->serviceStatus('shipping', 'pending', 'waiting')]),
            'http://invoicing.test/*' => Http::response(['data' => $this->serviceStatus('invoicing', 'pending', 'waiting')]),
            'http://notification.test/*' => Http::response(['data' => $this->serviceStatus('notification', 'pending', 'waiting')]),
        ]);

        $this->getJson('/api/orders/'.self::ORDER_ID.'/tracking')
            ->assertOk()
            ->assertJsonPath('data.overall_status', 'CREATED');
    }

    public function test_tracking_reports_failed_when_a_service_fails(): void
    {
        Order::create([
            'id' => self::ORDER_ID,
            'client_id' => 'c0a80101-0000-4000-8000-000000000004',
            'status' => 'CREATED',
            'total_amount' => '25.69',
        ]);

        Http::fake([
            'http://inventory.test/*' => Http::response(['data' => $this->serviceStatus('inventory', 'failed', 'rejected')]),
            '*' => Http::response(['data' => $this->serviceStatus('shipping', 'pending', 'waiting')]),
        ]);

        $this->getJson('/api/orders/'.self::ORDER_ID.'/tracking')
            ->assertOk()
            ->assertJsonPath('data.overall_status', 'CREATED')
            ->assertJsonPath('data.order.status', 'CREATED');
    }

    public function test_tracking_returns_not_found_without_querying_services_for_an_unknown_order(): void
    {
        Http::fake();

        $this->getJson('/api/orders/'.self::ORDER_ID.'/tracking')->assertNotFound();

        Http::assertNothingSent();
    }

    private function serviceStatus(string $service, string $state, string $status): array
    {
        return [
            'service' => $service,
            'state' => $state,
            'status' => $status,
            'message' => 'Status informado pelo serviço.',
            'updated_at' => null,
        ];
    }
}
