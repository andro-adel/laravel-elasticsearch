<?php

namespace App\Listeners;

use App\Events\RideDeleted;
use App\Services\ElasticsearchService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

class DeleteRideFromElasticsearch implements ShouldQueue
{
    public int $tries = 3;
    public int $backoff = 5;

    public function __construct(private ElasticsearchService $es) {}

    public function handle(RideDeleted $event): void
    {
        $this->es->deleteDocument(
            config('elasticsearch.indices.rides'),
            $event->rideId
        );
    }

    public function failed(RideDeleted $event, \Throwable $exception): void
    {
        Log::error('Failed to delete ride from Elasticsearch', [
            'ride_id'   => $event->rideId,
            'exception' => $exception->getMessage(),
        ]);
    }
}
