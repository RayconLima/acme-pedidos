<?php

namespace Tests\Feature;

use App\Models\Client;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ClientApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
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
            $table->uuid('client_id')->nullable();
        });
    }

    public function test_create_normalizes_email_and_list_returns_active_clients_by_name(): void
    {
        $this->postJson('/api/clients', [
            'name' => ' Zola Cliente ',
            'email' => ' ZOLA@EXAMPLE.COM ',
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Zola Cliente')
            ->assertJsonPath('data.email', 'zola@example.com')
            ->assertJsonPath('data.is_active', true);

        $this->postJson('/api/clients', [
            'name' => 'Ana Cliente',
            'email' => 'ana@example.com',
        ])->assertCreated();

        $this->getJson('/api/clients')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Ana Cliente')
            ->assertJsonPath('data.1.name', 'Zola Cliente');
    }

    public function test_email_must_be_unique_even_when_case_differs(): void
    {
        Client::create([
            'id' => 'c0a80101-0000-4000-8000-000000000001',
            'name' => 'Ana Cliente',
            'email' => 'ana@example.com',
            'is_active' => true,
        ]);

        $this->postJson('/api/clients', [
            'name' => 'Outra Ana',
            'email' => 'ANA@EXAMPLE.COM',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_update_archive_and_restore_preserve_client_referenced_by_orders(): void
    {
        $client = Client::create([
            'id' => 'c0a80101-0000-4000-8000-000000000001',
            'name' => 'Ana Cliente',
            'email' => 'ana@example.com',
            'is_active' => true,
        ]);
        DB::table('orders')->insert([
            'id' => 'c0a80101-0000-4000-8000-000000000010',
            'client_id' => $client->id,
        ]);

        $this->patchJson("/api/clients/{$client->id}", [
            'name' => 'Ana Lima',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Ana Lima');

        $this->deleteJson("/api/clients/{$client->id}")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->getJson('/api/clients')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson("/api/clients/{$client->id}")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('orders', [
            'id' => 'c0a80101-0000-4000-8000-000000000010',
            'client_id' => $client->id,
        ]);

        $this->patchJson("/api/clients/{$client->id}/restore")
            ->assertOk()
            ->assertJsonPath('data.is_active', true);
    }
}
