<?php

namespace Database\Seeders;

use App\Models\Client;
use Illuminate\Database\Seeder;

class ClientSeeder extends Seeder
{
    public function run(): void
    {
        $clients = [
            ['id' => '9f67a0f3-76fc-46b7-a47d-21b7346ee101', 'name' => 'André Oliveira', 'email' => 'andre@example.com'],
            ['id' => '9f67a0f3-76fc-46b7-a47d-21b7346ee102', 'name' => 'Luiza Santos', 'email' => 'luiza@example.com'],
            ['id' => '9f67a0f3-76fc-46b7-a47d-21b7346ee103', 'name' => 'Maria Silva', 'email' => 'maria@example.com'],
        ];

        foreach ($clients as $client) {
            Client::updateOrCreate(
                ['email' => $client['email']],
                [...$client, 'is_active' => true]
            );
        }
    }
}
