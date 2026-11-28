<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $query = <<<SQL
            CREATE TABLE IF NOT EXISTS processed_events (
                event_id        UUID PRIMARY KEY,
                event_type      VARCHAR(100) NOT NULL,
                occurred_at     TIMESTAMP    NOT NULL,
                processed_at    TIMESTAMP    NOT NULL DEFAULT NOW()
            );
        SQL;

        \DB::statement($query);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        \DB::statement('DROP TABLE IF EXISTS processed_events');
    }
};
