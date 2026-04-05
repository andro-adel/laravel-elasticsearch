<?php

namespace App\Console\Commands;

use App\Services\ElasticsearchService;
use Illuminate\Console\Command;

class CreateElasticsearchIndex extends Command
{
    protected $signature = 'elastic:create-index
                            {index : اسم الـ index (rides, drivers)}
                            {--force : حذف الـ index الموجود وإعادة إنشاءه}';

    protected $description = 'Create Elasticsearch index with proper mapping and settings';

    public function __construct(private ElasticsearchService $es)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $indexKey = $this->argument('index');
        $indexName = config("elasticsearch.indices.{$indexKey}", $indexKey);
        $force = $this->option('force');

        $this->info("Index name: {$indexName}");

        if ($this->es->indexExists($indexName)) {
            if (!$force) {
                $this->warn("Index [{$indexName}] already exists. Use --force to recreate it.");
                return self::SUCCESS;
            }

            if (!$this->confirm("Delete and recreate [{$indexName}]? All data will be lost!")) {
                $this->info('Aborted.');
                return self::SUCCESS;
            }

            $this->es->deleteIndex($indexName);
            $this->info("Deleted [{$indexName}].");
        }

        $mapping = match ($indexKey) {
            'drivers' => $this->es->getDriversMapping(),
            default   => $this->es->getRidesMapping(),
        };

        $this->es->createIndex($indexName, $mapping);
        $this->info("✓ Index [{$indexName}] created successfully.");
        $this->line('  Shards:   ' . config('elasticsearch.index_settings.number_of_shards'));
        $this->line('  Replicas: ' . config('elasticsearch.index_settings.number_of_replicas'));
        $this->line('  Dynamic:  strict');

        return self::SUCCESS;
    }
}
