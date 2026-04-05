<?php

namespace App\Listeners;

use App\Events\RideUpdated;
use App\Services\ElasticsearchService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

class UpdateRideInElasticsearch implements ShouldQueue
{
    public int $tries = 3;
    public int $backoff = 5;

    public function __construct(private ElasticsearchService $es) {}

    public function handle(RideUpdated $event): void
    {
        $ride = $event->ride;
        $indexName = config('elasticsearch.indices.rides');

        $this->es->updateDocument($indexName, $ride->id, [
            'status'      => $ride->status,
            'price'       => (float) $ride->price,
            'updated_at'  => $ride->updated_at->toIso8601String(),
        ]);
    }

    public function failed(RideUpdated $event, \Throwable $exception): void
    {
        Log::error('Failed to update ride in Elasticsearch', [
            'ride_id'   => $event->ride->id,
            'exception' => $exception->getMessage(),
        ]);
    }
}
