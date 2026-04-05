<?php

namespace App\Services;

use Elastic\Elasticsearch\ClientBuilder;
use Elastic\Elasticsearch\Client;
use Illuminate\Support\Facades\Log;

class ElasticsearchService
{
    protected Client $client;

    public function __construct()
    {
        $host = config('elasticsearch.scheme') . '://'
            . config('elasticsearch.host') . ':'
            . config('elasticsearch.port');

        $builder = ClientBuilder::create()
            ->setHosts([$host])
            ->setRetries(config('elasticsearch.retries', 2));

        if (config('elasticsearch.username')) {
            $builder->setBasicAuthentication(
                config('elasticsearch.username'),
                config('elasticsearch.password')
            );
        }

        if (config('elasticsearch.api_key')) {
            $builder->setApiKey(config('elasticsearch.api_key'));
        }

        if (!config('elasticsearch.ssl_verify')) {
            $builder->setSSLVerification(false);
        } elseif (config('elasticsearch.ca_cert')) {
            $builder->setSSLVerification(config('elasticsearch.ca_cert'));
        }

        $this->client = $builder->build();
    }

    // =========================================================================
    // Index Management
    // =========================================================================

    public function indexExists(string $indexName): bool
    {
        try {
            $response = $this->client->indices()->exists(['index' => $indexName]);
            return $response->getStatusCode() === 200;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function createIndex(string $indexName, array $body = []): array
    {
        $defaultBody = [
            'settings' => [
                'number_of_shards'   => config('elasticsearch.index_settings.number_of_shards', 3),
                'number_of_replicas' => config('elasticsearch.index_settings.number_of_replicas', 1),
                'refresh_interval'   => config('elasticsearch.index_settings.refresh_interval', '1s'),
                'index'              => [
                    'max_result_window' => config('elasticsearch.index_settings.max_result_window', 50000),
                ],
            ],
        ];

        $params = array_merge_recursive($defaultBody, $body);

        return $this->client->indices()->create([
            'index' => $indexName,
            'body'  => $params,
        ])->asArray();
    }

    public function deleteIndex(string $indexName): array
    {
        return $this->client->indices()->delete(['index' => $indexName])->asArray();
    }

    public function updateMapping(string $indexName, array $mapping): array
    {
        return $this->client->indices()->putMapping([
            'index' => $indexName,
            'body'  => $mapping,
        ])->asArray();
    }

    public function getMapping(string $indexName): array
    {
        return $this->client->indices()->getMapping(['index' => $indexName])->asArray();
    }

    public function refreshIndex(string $indexName): array
    {
        return $this->client->indices()->refresh(['index' => $indexName])->asArray();
    }

    // =========================================================================
    // Document CRUD
    // =========================================================================

    public function addDocument(string $indexName, string|int $id, array $data): array
    {
        return $this->client->index([
            'index' => $indexName,
            'id'    => $id,
            'body'  => $data,
        ])->asArray();
    }

    public function getDocument(string $indexName, string|int $id): array
    {
        return $this->client->get([
            'index' => $indexName,
            'id'    => $id,
        ])->asArray();
    }

    public function updateDocument(string $indexName, string|int $id, array $data): array
    {
        return $this->client->update([
            'index' => $indexName,
            'id'    => $id,
            'body'  => ['doc' => $data],
        ])->asArray();
    }

    public function deleteDocument(string $indexName, string|int $id): array
    {
        return $this->client->delete([
            'index' => $indexName,
            'id'    => $id,
        ])->asArray();
    }

    public function documentExists(string $indexName, string|int $id): bool
    {
        try {
            $response = $this->client->exists(['index' => $indexName, 'id' => $id]);
            return $response->getStatusCode() === 200;
        } catch (\Throwable $e) {
            return false;
        }
    }

    // =========================================================================
    // Bulk Operations
    // =========================================================================

    /**
     * Bulk index multiple documents in a single HTTP request.
     * أسرع بـ 10x-100x من إرسال كل document على حدة.
     *
     * @param string $indexName
     * @param array  $documents  [ ['id' => 1, 'data' => [...]], ... ]
     * @return array
     */
    public function bulkIndex(string $indexName, array $documents): array
    {
        $params = ['body' => []];

        foreach ($documents as $doc) {
            $params['body'][] = [
                'index' => [
                    '_index' => $indexName,
                    '_id'    => $doc['id'],
                ],
            ];
            $params['body'][] = $doc['data'];
        }

        $response = $this->client->bulk($params)->asArray();

        if ($response['errors']) {
            $errors = collect($response['items'])
                ->filter(fn($item) => isset($item['index']['error']))
                ->pluck('index.error')
                ->all();

            Log::warning('Elasticsearch bulk index had errors', ['errors' => $errors]);
        }

        return $response;
    }

    public function bulkDelete(string $indexName, array $ids): array
    {
        $params = ['body' => []];

        foreach ($ids as $id) {
            $params['body'][] = [
                'delete' => [
                    '_index' => $indexName,
                    '_id'    => $id,
                ],
            ];
        }

        return $this->client->bulk($params)->asArray();
    }

    // =========================================================================
    // Search
    // =========================================================================

    public function search(string $indexName, array $query): array
    {
        return $this->client->search([
            'index' => $indexName,
            'body'  => $query,
        ])->asArray();
    }

    /**
     * Full-text search using match query.
     *
     * @param string $indexName
     * @param string $field      الـ field اللي هنبحث فيه
     * @param string $value      النص اللي بنبحث عنه
     * @param int    $size       عدد النتائج
     * @param int    $from       offset للـ pagination
     */
    public function fullTextSearch(string $indexName, string $field, string $value, int $size = 10, int $from = 0): array
    {
        return $this->search($indexName, [
            'from'  => $from,
            'size'  => $size,
            'query' => [
                'match' => [
                    $field => [
                        'query'     => $value,
                        'fuzziness' => 'AUTO',
                    ],
                ],
            ],
            'highlight' => [
                'fields' => [$field => new \stdClass()],
            ],
        ]);
    }

    /**
     * Bool query - الأساس في كل بحث معقد.
     *
     * @param string $indexName
     * @param array  $must       شروط لازم تتحقق (تأثر في الـ score)
     * @param array  $filter     شروط لازم تتحقق (ما تأثرش في الـ score - أسرع)
     * @param array  $should     شروط أحسن لو تحققت (ترفع الـ score)
     * @param array  $mustNot    شروط لازم ما تتحققش
     * @param int    $size
     * @param int    $from
     * @param array  $sort
     */
    public function boolSearch(
        string $indexName,
        array $must = [],
        array $filter = [],
        array $should = [],
        array $mustNot = [],
        int $size = 10,
        int $from = 0,
        array $sort = []
    ): array {
        $boolQuery = array_filter([
            'must'     => $must,
            'filter'   => $filter,
            'should'   => $should,
            'must_not' => $mustNot,
        ]);

        $body = [
            'from'  => $from,
            'size'  => $size,
            'query' => ['bool' => $boolQuery],
        ];

        if (!empty($sort)) {
            $body['sort'] = $sort;
        }

        return $this->search($indexName, $body);
    }

    /**
     * Geo Distance Search - إيجاد documents قريبة من نقطة جغرافية.
     * مثال: إيجاد الـ drivers في دائرة 5km من موقع المستخدم.
     *
     * @param string $indexName
     * @param string $geoField     اسم الـ geo_point field في الـ mapping
     * @param float  $lat          خط العرض
     * @param float  $lon          خط الطول
     * @param string $distance     المسافة مثل "5km" أو "10mi"
     * @param array  $extraFilters فلاتر إضافية
     * @param string $sortOrder    ترتيب حسب المسافة 'asc' أو 'desc'
     */
    public function geoDistanceSearch(
        string $indexName,
        string $geoField,
        float $lat,
        float $lon,
        string $distance = '5km',
        array $extraFilters = [],
        string $sortOrder = 'asc',
        int $size = 10
    ): array {
        $filters = array_merge(
            [
                [
                    'geo_distance' => [
                        'distance'  => $distance,
                        $geoField   => ['lat' => $lat, 'lon' => $lon],
                    ],
                ],
            ],
            $extraFilters
        );

        return $this->search($indexName, [
            'size'  => $size,
            'query' => [
                'bool' => ['filter' => $filters],
            ],
            'sort'  => [
                [
                    '_geo_distance' => [
                        $geoField   => ['lat' => $lat, 'lon' => $lon],
                        'order'     => $sortOrder,
                        'unit'      => 'km',
                        'mode'      => 'min',
                    ],
                ],
            ],
            'script_fields' => [
                'distance_km' => [
                    'script' => [
                        'source' => "doc['{$geoField}'].arcDistance(params.lat, params.lon) / 1000",
                        'params' => ['lat' => $lat, 'lon' => $lon],
                    ],
                ],
            ],
        ]);
    }

    /**
     * Aggregations - للإحصائيات والتحليل.
     * مثال: عدد الرحلات بكل status، متوسط السعر، إيراد يومي.
     *
     * @param string $indexName
     * @param array  $aggs       تعريف الـ aggregations
     * @param array  $query      query للتصفية قبل التجميع
     */
    public function aggregate(string $indexName, array $aggs, array $query = []): array
    {
        $body = [
            'size' => 0,
            'aggs' => $aggs,
        ];

        if (!empty($query)) {
            $body['query'] = $query;
        }

        return $this->search($indexName, $body);
    }

    /**
     * Search After - الـ pagination الكفء للبيانات الكبيرة.
     * بديل لـ from/size عند الصفحات الكبيرة.
     *
     * @param string     $indexName
     * @param array      $query
     * @param array      $sort            لازم يكون فيه field unique زي _id
     * @param array|null $searchAfterValues قيم من الـ sort الأخير (null للصفحة الأولى)
     * @param int        $size
     */
    public function searchAfter(
        string $indexName,
        array $query,
        array $sort,
        ?array $searchAfterValues = null,
        int $size = 10
    ): array {
        $body = [
            'size'  => $size,
            'query' => $query,
            'sort'  => $sort,
        ];

        if ($searchAfterValues !== null) {
            $body['search_after'] = $searchAfterValues;
        }

        return $this->search($indexName, $body);
    }

    // =========================================================================
    // Rides-Specific Mapping
    // =========================================================================

    /**
     * إنشاء الـ mapping الكامل لـ rides index.
     * يتم استدعاؤه مرة واحدة عند إنشاء الـ index.
     */
    public function getRidesMapping(): array
    {
        return [
            'mappings' => [
                'dynamic' => 'strict',
                'properties' => [
                    'ride_id'           => ['type' => 'keyword'],
                    'driver_id'         => ['type' => 'keyword'],
                    'user_id'           => ['type' => 'keyword'],
                    'pickup_location'   => ['type' => 'geo_point'],
                    'dropoff_location'  => ['type' => 'geo_point'],
                    'price'             => ['type' => 'float'],
                    'status'            => [
                        'type'   => 'keyword',
                        'fields' => [
                            'text' => ['type' => 'text'],
                        ],
                    ],
                    'timestamp'         => [
                        'type'   => 'date',
                        'format' => 'strict_date_optional_time||epoch_millis',
                    ],
                    'created_at'        => ['type' => 'date', 'format' => 'strict_date_optional_time||epoch_millis'],
                    'updated_at'        => ['type' => 'date', 'format' => 'strict_date_optional_time||epoch_millis'],
                ],
            ],
        ];
    }

    /**
     * إنشاء الـ mapping الكامل لـ logs index.
     * مُصمَّم لاستخدامه في Kibana Discover و Logs وعمل Dashboards.
     */
    public function getLogsMapping(): array
    {
        return [
            'mappings' => [
                'dynamic' => false,
                'properties' => [
                    '@timestamp'  => ['type' => 'date'],
                    'level'       => ['type' => 'keyword'],
                    'message'     => [
                        'type'   => 'text',
                        'fields' => ['keyword' => ['type' => 'keyword', 'ignore_above' => 512]],
                    ],
                    'channel'     => ['type' => 'keyword'],
                    'event'       => ['type' => 'keyword'],
                    'environment' => ['type' => 'keyword'],
                    'request_id'  => ['type' => 'keyword'],
                    'user_id'     => ['type' => 'keyword'],
                    'ride_id'     => ['type' => 'keyword'],
                    'driver_id'   => ['type' => 'keyword'],
                    'url'         => [
                        'type'   => 'keyword',
                        'fields' => ['text' => ['type' => 'text']],
                    ],
                    'method'      => ['type' => 'keyword'],
                    'status_code' => ['type' => 'integer'],
                    'duration_ms' => ['type' => 'float'],
                    'price'       => ['type' => 'float'],
                    'status'      => ['type' => 'keyword'],
                    'error'       => ['type' => 'text'],
                    'trace'       => ['type' => 'text', 'index' => false],
                ],
            ],
        ];
    }

    /**
     * إنشاء الـ mapping الكامل لـ drivers index.
     */
    public function getDriversMapping(): array
    {
        return [
            'mappings' => [
                'dynamic' => 'strict',
                'properties' => [
                    'driver_id'        => ['type' => 'keyword'],
                    'name'             => [
                        'type'   => 'text',
                        'fields' => [
                            'keyword' => ['type' => 'keyword'],
                        ],
                    ],
                    'status'           => ['type' => 'keyword'],
                    'current_location' => ['type' => 'geo_point'],
                    'created_at'       => ['type' => 'date', 'format' => 'strict_date_optional_time||epoch_millis'],
                ],
            ],
        ];
    }

    // =========================================================================
    // Cluster Info
    // =========================================================================

    public function clusterHealth(): array
    {
        return $this->client->cluster()->health()->asArray();
    }

    public function indexStats(string $indexName): array
    {
        return $this->client->indices()->stats(['index' => $indexName])->asArray();
    }
}
