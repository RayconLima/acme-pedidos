<?php

namespace Tests\Feature;

use App\Models\OrderNotification;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NotificationsApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::connection('sqlite')->create('order_notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('event_id')->unique();
            $table->uuid('order_id')->unique();
            $table->uuid('client_id');
            $table->string('status', 20);
            $table->json('payload');
            $table->timestamps();
        });

        $migration = require database_path('migrations/2027_01_01_000001_add_read_at_to_order_notifications_table.php');
        $migration->up();
    }

    public function test_it_lists_notifications_with_unread_count_and_pagination(): void
    {
        $unread = $this->createNotification(
            'c0a80101-0000-4000-8000-000000000010',
            'c0a80101-0000-4000-8000-000000000011',
            'c0a80101-0000-4000-8000-000000000012',
        );
        $read = $this->createNotification(
            'c0a80101-0000-4000-8000-000000000020',
            'c0a80101-0000-4000-8000-000000000021',
            'c0a80101-0000-4000-8000-000000000022',
            now(),
        );
        DB::table('order_notifications')
            ->where('id', $unread->id)
            ->update(['created_at' => '2027-01-01 10:00:00']);
        DB::table('order_notifications')
            ->where('id', $read->id)
            ->update(['created_at' => '2027-01-01 10:01:00']);

        $this->getJson('/api/notifications?per_page=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.unread_count', 1)
            ->assertJsonPath('data.0.id', $read->id)
            ->assertJsonPath('data.0.type', 'order_created')
            ->assertJsonPath('data.0.items_count', 1);

        $this->getJson('/api/notifications?per_page=1&page=2')
            ->assertOk()
            ->assertJsonPath('data.0.id', $unread->id);
    }

    public function test_marking_a_notification_as_read_is_idempotent(): void
    {
        $notification = $this->createNotification(
            'c0a80101-0000-4000-8000-000000000030',
            'c0a80101-0000-4000-8000-000000000031',
            'c0a80101-0000-4000-8000-000000000032',
        );

        $this->patchJson('/api/notifications/'.$notification->id.'/read')
            ->assertOk()
            ->assertJsonPath('data.id', $notification->id)
            ->assertJsonPath('data.read_at', fn ($value) => is_string($value));

        $this->patchJson('/api/notifications/'.$notification->id.'/read')
            ->assertOk()
            ->assertJsonPath('data.id', $notification->id);

        $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('meta.unread_count', 0);
    }

    public function test_marking_an_unknown_notification_returns_not_found(): void
    {
        $this->patchJson('/api/notifications/c0a80101-0000-4000-8000-000000000099/read')
            ->assertNotFound();
    }

    private function createNotification(
        string $id,
        string $eventId,
        string $orderId,
        mixed $readAt = null,
    ): OrderNotification {
        return OrderNotification::query()->create([
            'id' => $id,
            'event_id' => $eventId,
            'order_id' => $orderId,
            'client_id' => 'c0a80101-0000-4000-8000-000000000099',
            'status' => 'pending',
            'payload' => [
                'type' => 'order_created',
                'items' => [['product_id' => 'product-1']],
            ],
            'read_at' => $readAt,
        ]);
    }
}
