<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dead_letter_events', function (Blueprint $table): void {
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
    }

    public function down(): void
    {
        Schema::dropIfExists('dead_letter_events');
    }
};
