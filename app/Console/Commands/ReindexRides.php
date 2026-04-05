<?php

namespace App\Console\Commands;

use App\Models\Ride;
use App\Services\ElasticsearchService;
use Illuminate\Console\Command;

class ReindexRides extends Command
{
    protected $signature = 'elastic:reindex
                            {--chunk=500 : عدد الـ records في كل batch}
                            {--fresh : حذف الـ index وإعادة إنشاءه أولاً}';

    protected $description = 'Bulk sync all rides from database to Elasticsearch';

    public function __construct(private ElasticsearchService $es)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $indexName = config('elasticsearch.indices.rides');
        $chunkSize = (int) $this->option('chunk');

        if ($this->option('fresh')) {
            if ($this->es->indexExists($indexName)) {
                $this->es->deleteIndex($indexName);
                $this->info("Deleted old index [{$indexName}].");
            }
            $this->es->createIndex($indexName, $this->es->getRidesMapping());
            $this->info("Created fresh index [{$indexName}].");
        } elseif (!$this->es->indexExists($indexName)) {
            $this->es->createIndex($indexName, $this->es->getRidesMapping());
            $this->info("Created index [{$indexName}].");
        }

        $total = Ride::count();
        if ($total === 0) {
            $this->warn('No rides found in database.');
            return self::SUCCESS;
        }

        $this->info("Indexing {$total} rides in chunks of {$chunkSize}...");
        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $indexed = 0;

        Ride::query()->chunk($chunkSize, function ($rides) use ($indexName, $bar, &$indexed) {
            $documents = $rides->map(function ($ride) {
                return [
                    'id'   => $ride->id,
                    'data' => [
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
                    ],
                ];
            })->all();

            $this->es->bulkIndex($indexName, $documents);
            $indexed += count($documents);
            $bar->advance(count($documents));
        });

        $bar->finish();
        $this->newLine();
        $this->info("✓ Successfully indexed {$indexed} rides into [{$indexName}].");

        return self::SUCCESS;
    }
}
