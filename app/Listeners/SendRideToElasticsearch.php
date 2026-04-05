<?php

namespace App\Listeners;

use App\Events\RideCreated;
use App\Services\ElasticsearchService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

class SendRideToElasticsearch implements ShouldQueue
{
    public int $tries = 3;
    public int $backoff = 5;

    public function __construct(private ElasticsearchService $es) {}

    public function handle(RideCreated $event): void
    {
        $ride = $event->ride;
        $indexName = config('elasticsearch.indices.rides');

        if (!$this->es->indexExists($indexName)) {
            $this->es->createIndex($indexName, $this->es->getRidesMapping());
        }

        $this->es->addDocument($indexName, $ride->id, [
            'ride_id'          => (string) $ride->id,
            'driver_id'        => (string) $ride->driver_id,
            'user_id'          => (string) $ride->user_id,
            'pickup_location'  => ['lat' => $ride->pickup_lat,  'lon' => $ride->pickup_lng],
            'dropoff_location' => ['lat' => $ride->dropoff_lat, 'lon' => $ride->dropoff_lng],
            'price'            => (float) $ride->price,
            'status'           => $ride->status,
            'timestamp'        => $ride->created_at->toIso8601String(),
            'created_at'       => $ride->created_at->toIso8601String(),
            'updated_at'       => $ride->updated_at->toIso8601String(),
        ]);
    }

    public function failed(RideCreated $event, \Throwable $exception): void
    {
        Log::error('Failed to index ride in Elasticsearch', [
            'ride_id'   => $event->ride->id,
            'exception' => $exception->getMessage(),
        ]);
    }
}
