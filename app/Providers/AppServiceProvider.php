<?php

namespace App\Providers;

use App\Events\RideCreated;
use App\Events\RideDeleted;
use App\Events\RideUpdated;
use App\Listeners\DeleteRideFromElasticsearch;
use App\Listeners\SendRideToElasticsearch;
use App\Listeners\UpdateRideInElasticsearch;
use App\Services\ElasticsearchService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ElasticsearchService::class, function ($app) {
            return new ElasticsearchService();
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(RideCreated::class, SendRideToElasticsearch::class);
        Event::listen(RideUpdated::class, UpdateRideInElasticsearch::class);
        Event::listen(RideDeleted::class, DeleteRideFromElasticsearch::class);
    }
}
