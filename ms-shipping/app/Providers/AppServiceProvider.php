<?php

namespace App\Providers;

use Acme\EventContracts\Processing\ProcessedEventStore;
use App\Infrastructure\Persistence\EloquentProcessedEventStore;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ProcessedEventStore::class, EloquentProcessedEventStore::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
