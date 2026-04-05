<?php

namespace App\Console\Commands;

use App\Models\Driver;
use App\Models\Ride;
use App\Models\User;
use App\Services\ElasticsearchService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ElasticSetup extends Command
{
    protected $signature = 'elastic:setup
                            {--rides=2000 : عدد الرحلات اللي هيتم إنشاؤها}
                            {--days=30   : البيانات تكون موزعة على كام يوم ماضي}';

    protected $description = 'إعداد كامل للمشروع: migrations + DB data + Elasticsearch indices + Logs (idempotent - آمن للتشغيل أكتر من مرة)';

    private ElasticsearchService $es;
    private string $ridesIndex;
    private string $logsIndex;

    public function __construct(ElasticsearchService $es)
    {
        parent::__construct();
        $this->es = $es;
    }

    public function handle(): int
    {
        $this->ridesIndex = config('elasticsearch.indices.rides');
        $this->logsIndex  = config('elasticsearch.indices.logs');

        $totalRides = (int) $this->option('rides');
        $days       = (int) $this->option('days');

        $this->line('');
        $this->line('╔══════════════════════════════════════════════════╗');
        $this->line('║         🚀  Elastic Setup — Laravel Rides         ║');
        $this->line('╚══════════════════════════════════════════════════╝');
        $this->line('');

        // ── الخطوة 1: التحقق من اتصال Elasticsearch ─────────────────────────
        $this->step(1, 'التحقق من اتصال Elasticsearch...');
        if (!$this->checkElasticsearchConnection()) {
            return self::FAILURE;
        }

        // ── الخطوة 2: تشغيل الـ Migrations ───────────────────────────────────
        $this->step(2, 'تشغيل Database Migrations...');
        $this->callSilently('migrate', ['--force' => true]);
        $this->ok('Migrations جاهزة.');

        // ── الخطوة 3: مسح البيانات القديمة (Idempotent) ──────────────────────
        $this->step(3, 'مسح البيانات القديمة من DB...');
        DB::table('rides')->truncate();
        DB::table('drivers')->truncate();
        DB::table('users')->truncate();
        $this->ok('تم مسح جداول rides / drivers / users.');

        // ── الخطوة 4: حذف وإعادة إنشاء Elasticsearch Indices ───────────────
        $this->step(4, 'إعادة إنشاء Elasticsearch Indices...');
        $this->recreateIndex($this->ridesIndex, $this->es->getRidesMapping());
        $this->recreateIndex($this->logsIndex,  $this->es->getLogsMapping());
        $this->ok("Indices [{$this->ridesIndex}] و [{$this->logsIndex}] جاهزة.");

        // ── الخطوة 5: إنشاء Users و Drivers ──────────────────────────────────
        $this->step(5, 'إنشاء Users و Drivers...');
        User::factory(50)->create();
        Driver::factory(20)->create();
        $this->ok('50 user + 20 driver تم إنشاؤهم.');

        // ── الخطوة 6: إنشاء الرحلات في DB مع timestamps موزعة ────────────────
        $this->step(6, "إنشاء {$totalRides} رحلة في DB...");
        $rides = $this->generateRides($totalRides, $days);
        $this->ok("{$totalRides} رحلة تم إنشاؤها في DB.");

        // ── الخطوة 7: Bulk Index الرحلات في Elasticsearch ────────────────────
        $this->step(7, 'Bulk Index الرحلات في Elasticsearch...');
        $indexed = $this->bulkIndexRides();
        $this->ok("{$indexed} رحلة تم إرسالها لـ Elasticsearch.");

        // ── الخطوة 8: توليد وإرسال Logs ──────────────────────────────────────
        $this->step(8, 'توليد وإرسال Application Logs لـ Elasticsearch...');
        $logsCount = $this->generateAndIndexLogs($rides);
        $this->ok("{$logsCount} log entry تم إرسالها لـ Elasticsearch.");

        // ── ملخص نهائي ────────────────────────────────────────────────────────
        $this->printSummary();

        return self::SUCCESS;
    }

    // =========================================================================
    // Private Helpers
    // =========================================================================

    private function checkElasticsearchConnection(): bool
    {
        try {
            $health = $this->es->clusterHealth();
            $status = $health['status'] ?? 'unknown';
            $color  = match ($status) {
                'green'  => '<fg=green>● green</>',
                'yellow' => '<fg=yellow>● yellow</>',
                'red'    => '<fg=red>● red</>',
                default  => $status,
            };
            $this->line("   Cluster: {$health['cluster_name']} — Status: {$color}");
            $this->line("   Nodes: {$health['number_of_nodes']}   Active Shards: {$health['active_shards']}");
            $this->ok('Elasticsearch متصل ويعمل.');
            return true;
        } catch (\Throwable $e) {
            $this->error('❌ تعذّر الاتصال بـ Elasticsearch: ' . $e->getMessage());
            $this->line('   تأكد أن Docker يعمل: <comment>docker ps</comment>');
            $this->line('   ثم شغّل: <comment>docker compose up -d</comment>');
            return false;
        }
    }

    private function recreateIndex(string $name, array $mapping): void
    {
        if ($this->es->indexExists($name)) {
            $this->es->deleteIndex($name);
            $this->line("   <comment>حذف index قديم [{$name}]</comment>");
        }
        $this->es->createIndex($name, $mapping);
        $this->line("   <info>إنشاء index [{$name}] ✓</info>");
    }

    private function generateRides(int $total, int $days): \Illuminate\Support\Collection
    {
        $statuses = [
            'completed'   => 65,
            'cancelled'   => 15,
            'in_progress' => 12,
            'pending'     => 8,
        ];

        $cairoAreas = [
            ['lat' => 30.0444, 'lon' => 31.2357],
            ['lat' => 30.0648, 'lon' => 31.3398],
            ['lat' => 30.0578, 'lon' => 31.2096],
            ['lat' => 30.0170, 'lon' => 31.4567],
            ['lat' => 30.0627, 'lon' => 31.2185],
            ['lat' => 29.9601, 'lon' => 31.2569],
            ['lat' => 30.0900, 'lon' => 31.3234],
            ['lat' => 30.1065, 'lon' => 31.2420],
            ['lat' => 30.1200, 'lon' => 31.6500],
            ['lat' => 29.9285, 'lon' => 30.9241],
        ];

        $priceRanges = [
            'completed'   => [25, 280],
            'cancelled'   => [0,  30],
            'in_progress' => [30, 200],
            'pending'     => [20, 100],
        ];

        $rows     = [];
        $chunkSize = 500;

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        for ($i = 0; $i < $total; $i++) {
            $status        = $this->weightedRandom($statuses);
            $pickup        = $cairoAreas[array_rand($cairoAreas)];
            $dropoff       = $cairoAreas[array_rand($cairoAreas)];
            [$minP, $maxP] = $priceRanges[$status];
            $price         = round(mt_rand($minP * 100, $maxP * 100) / 100, 2);
            $createdAt     = Carbon::now()->subDays(mt_rand(0, $days))->subHours(mt_rand(0, 23))->subMinutes(mt_rand(0, 59));
            $updatedAt     = (clone $createdAt)->addMinutes(mt_rand(1, 60));

            $rows[] = [
                'user_id'     => mt_rand(1, 50),
                'driver_id'   => mt_rand(1, 20),
                'pickup_lat'  => $pickup['lat']  + (mt_rand(-50, 50) / 10000),
                'pickup_lng'  => $pickup['lon']  + (mt_rand(-50, 50) / 10000),
                'dropoff_lat' => $dropoff['lat'] + (mt_rand(-50, 50) / 10000),
                'dropoff_lng' => $dropoff['lon'] + (mt_rand(-50, 50) / 10000),
                'price'       => $price,
                'status'      => $status,
                'created_at'  => $createdAt->toDateTimeString(),
                'updated_at'  => $updatedAt->toDateTimeString(),
            ];

            if (count($rows) >= $chunkSize) {
                DB::table('rides')->insert($rows);
                $bar->advance(count($rows));
                $rows = [];
            }
        }

        if (!empty($rows)) {
            DB::table('rides')->insert($rows);
            $bar->advance(count($rows));
        }

        $bar->finish();
        $this->newLine();

        return Ride::select(['id', 'user_id', 'driver_id', 'status', 'price', 'created_at', 'updated_at'])->get();
    }

    private function bulkIndexRides(): int
    {
        $indexName = $this->ridesIndex;
        $indexed   = 0;
        $chunkSize = 500;

        $bar = $this->output->createProgressBar(Ride::count());
        $bar->start();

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

        return $indexed;
    }

    private function generateAndIndexLogs(\Illuminate\Support\Collection $rides): int
    {
        $logDocs    = [];
        $logId      = 1;
        $httpRoutes = [
            ['GET',  '/api/rides',                    200, [15, 80]],
            ['GET',  '/api/rides',                    200, [12, 60]],
            ['POST', '/api/rides',                    201, [20, 120]],
            ['GET',  '/api/search/rides',             200, [30, 200]],
            ['GET',  '/api/search/rides/nearby',      200, [25, 180]],
            ['GET',  '/api/search/rides/stats',       200, [40, 250]],
            ['GET',  '/api/search/rides/scroll',      200, [18, 90]],
            ['GET',  '/api/rides/999999',              404, [5, 20]],
            ['POST', '/api/rides',                    422, [8, 30]],
            ['GET',  '/api/search/rides',             500, [5, 15]],
        ];

        $errorMessages = [
            'Connection refused to database after 3 retries',
            'Queue job failed: Elasticsearch timeout after 30s',
            'Validation error: price must be a positive number',
            'Model not found: Ride #999999 does not exist',
            'Elasticsearch bulk index partial failure: 2 documents rejected',
            'Memory limit exceeded while processing bulk import',
        ];

        foreach ($rides as $ride) {
            $ts = $ride->created_at->toIso8601String();

            $logDocs[] = [
                'id'   => $logId++,
                'data' => [
                    '@timestamp'  => $ts,
                    'level'       => 'info',
                    'channel'     => 'rides',
                    'event'       => 'ride.created',
                    'message'     => "New ride #{$ride->id} created — status: {$ride->status}",
                    'ride_id'     => (string) $ride->id,
                    'user_id'     => (string) $ride->user_id,
                    'driver_id'   => (string) $ride->driver_id,
                    'price'       => (float) $ride->price,
                    'status'      => $ride->status,
                    'environment' => 'local',
                    'request_id'  => (string) Str::uuid(),
                ],
            ];

            if ($ride->status === 'completed') {
                $payTs = $ride->updated_at->toIso8601String();
                $logDocs[] = [
                    'id'   => $logId++,
                    'data' => [
                        '@timestamp'  => $payTs,
                        'level'       => 'info',
                        'channel'     => 'payments',
                        'event'       => 'payment.processed',
                        'message'     => "Payment of {$ride->price} EGP processed for ride #{$ride->id}",
                        'ride_id'     => (string) $ride->id,
                        'user_id'     => (string) $ride->user_id,
                        'price'       => (float) $ride->price,
                        'status'      => 'success',
                        'environment' => 'local',
                        'request_id'  => (string) Str::uuid(),
                    ],
                ];
            }

            if ($ride->status === 'cancelled') {
                $reasons = [
                    'User cancelled the trip before driver arrival',
                    'Driver did not show up within 10 minutes',
                    'User requested wrong destination',
                    'Payment method declined',
                ];
                $logDocs[] = [
                    'id'   => $logId++,
                    'data' => [
                        '@timestamp'  => $ride->updated_at->toIso8601String(),
                        'level'       => 'warning',
                        'channel'     => 'rides',
                        'event'       => 'ride.cancelled',
                        'message'     => "Ride #{$ride->id} cancelled — " . $reasons[array_rand($reasons)],
                        'ride_id'     => (string) $ride->id,
                        'user_id'     => (string) $ride->user_id,
                        'driver_id'   => (string) $ride->driver_id,
                        'environment' => 'local',
                        'request_id'  => (string) Str::uuid(),
                    ],
                ];
            }

            $esTs = $ride->created_at->addSeconds(mt_rand(1, 5))->toIso8601String();
            $logDocs[] = [
                'id'   => $logId++,
                'data' => [
                    '@timestamp'  => $esTs,
                    'level'       => 'info',
                    'channel'     => 'elasticsearch',
                    'event'       => 'elasticsearch.indexed',
                    'message'     => "Ride #{$ride->id} indexed in Elasticsearch successfully",
                    'ride_id'     => (string) $ride->id,
                    'duration_ms' => (float) mt_rand(5, 80),
                    'environment' => 'local',
                    'request_id'  => (string) Str::uuid(),
                ],
            ];
        }

        $httpCount = (int) ($rides->count() * 0.4);
        $startDate = Carbon::now()->subDays((int) $this->option('days'));
        for ($i = 0; $i < $httpCount; $i++) {
            $route     = $httpRoutes[array_rand($httpRoutes)];
            $ts        = (clone $startDate)->addSeconds(mt_rand(0, (int) $this->option('days') * 86400))->toIso8601String();
            $isError   = $route[2] >= 400;
            $logDocs[] = [
                'id'   => $logId++,
                'data' => [
                    '@timestamp'  => $ts,
                    'level'       => $isError ? ($route[2] >= 500 ? 'error' : 'warning') : 'info',
                    'channel'     => 'http',
                    'event'       => 'http.request',
                    'message'     => "{$route[0]} {$route[1]} → {$route[2]}",
                    'method'      => $route[0],
                    'url'         => $route[1],
                    'status_code' => $route[2],
                    'duration_ms' => (float) mt_rand($route[3][0] * 10, $route[3][1] * 10) / 10,
                    'user_id'     => (string) mt_rand(1, 50),
                    'environment' => 'local',
                    'request_id'  => (string) Str::uuid(),
                    'error'       => $isError ? $errorMessages[array_rand($errorMessages)] : null,
                ],
            ];
        }

        $errorCount = 30;
        for ($i = 0; $i < $errorCount; $i++) {
            $ts = (clone $startDate)->addSeconds(mt_rand(0, (int) $this->option('days') * 86400))->toIso8601String();
            $logDocs[] = [
                'id'   => $logId++,
                'data' => [
                    '@timestamp'  => $ts,
                    'level'       => 'error',
                    'channel'     => 'app',
                    'event'       => 'app.error',
                    'message'     => $errorMessages[array_rand($errorMessages)],
                    'environment' => 'local',
                    'request_id'  => (string) Str::uuid(),
                    'error'       => $errorMessages[array_rand($errorMessages)],
                    'trace'       => '#0 app/Services/ElasticsearchService.php(175): bulk()\n#1 app/Console/Commands/ReindexRides.php(60): bulkIndex()',
                ],
            ];
        }

        $bar   = $this->output->createProgressBar(count($logDocs));
        $bar->start();
        $total = 0;

        foreach (array_chunk($logDocs, 500) as $chunk) {
            $this->es->bulkIndex($this->logsIndex, $chunk);
            $total += count($chunk);
            $bar->advance(count($chunk));
        }

        $bar->finish();
        $this->newLine();

        return $total;
    }

    private function printSummary(): void
    {
        $ridesStats = Ride::selectRaw('status, count(*) as cnt, avg(price) as avg_price, sum(price) as total_price')
            ->groupBy('status')
            ->get();

        $this->line('');
        $this->line('╔══════════════════════════════════════════════════╗');
        $this->line('║                   ✅  الملخص النهائي              ║');
        $this->line('╚══════════════════════════════════════════════════╝');
        $this->line('');

        $this->table(
            ['Status', 'عدد الرحلات', 'متوسط السعر', 'إجمالي الإيراد'],
            $ridesStats->map(fn($r) => [
                $r->status,
                number_format($r->cnt),
                number_format($r->avg_price, 2) . ' EGP',
                number_format($r->total_price, 2) . ' EGP',
            ])->toArray()
        );

        $totalRevenue = $ridesStats->where('status', 'completed')->sum('total_price');

        $this->line('');
        $this->line('  <fg=cyan>الآن روح على Kibana:</>  http://localhost:5601');
        $this->line('');
        $this->line('  الخطوات التالية:');
        $this->line('  1. Stack Management → Data Views → Create data view');
        $this->line("     Index pattern: <comment>{$this->ridesIndex}</comment>   Timestamp: <comment>timestamp</comment>");
        $this->line("     Index pattern: <comment>{$this->logsIndex}</comment>    Timestamp: <comment>@timestamp</comment>");
        $this->line('  2. Discover → اختر الـ data view وابدأ الاستكشاف');
        $this->line('  3. راجع ملف KIBANA_BEST_PRACTICES.md للخطوات التفصيلية');
        $this->line('');
        $this->info("  Total Revenue (completed rides): " . number_format($totalRevenue, 2) . " EGP");
        $this->line('');
    }

    private function step(int $n, string $msg): void
    {
        $this->line("<fg=cyan>─── Step {$n}:</> {$msg}");
    }

    private function ok(string $msg): void
    {
        $this->line("   <fg=green>✓</> {$msg}");
        $this->line('');
    }

    private function weightedRandom(array $weights): string
    {
        $total = array_sum($weights);
        $r     = mt_rand(1, $total);
        $cum   = 0;
        foreach ($weights as $key => $w) {
            $cum += $w;
            if ($r <= $cum) {
                return $key;
            }
        }
        return array_key_first($weights);
    }
}
