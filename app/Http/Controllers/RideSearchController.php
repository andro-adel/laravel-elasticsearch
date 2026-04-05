<?php

namespace App\Http\Controllers;

use App\Services\ElasticsearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RideSearchController extends Controller
{
    public function __construct(private ElasticsearchService $es) {}

    /**
     * بحث عام في الرحلات باستخدام bool query.
     * GET /api/search/rides?status=completed&min_price=20&max_price=100&page=1
     */
    public function search(Request $request): JsonResponse
    {
        $indexName = config('elasticsearch.indices.rides');
        $size = (int) $request->get('per_page', 10);
        $from = ((int) $request->get('page', 1) - 1) * $size;

        $filters = [];

        if ($request->filled('status')) {
            $filters[] = ['term' => ['status' => $request->status]];
        }

        if ($request->filled('driver_id')) {
            $filters[] = ['term' => ['driver_id' => (string) $request->driver_id]];
        }

        if ($request->filled('user_id')) {
            $filters[] = ['term' => ['user_id' => (string) $request->user_id]];
        }

        if ($request->filled('min_price') || $request->filled('max_price')) {
            $range = [];
            if ($request->filled('min_price')) {
                $range['gte'] = (float) $request->min_price;
            }
            if ($request->filled('max_price')) {
                $range['lte'] = (float) $request->max_price;
            }
            $filters[] = ['range' => ['price' => $range]];
        }

        if ($request->filled('date_from') || $request->filled('date_to')) {
            $range = [];
            if ($request->filled('date_from')) {
                $range['gte'] = $request->date_from;
            }
            if ($request->filled('date_to')) {
                $range['lte'] = $request->date_to;
            }
            $filters[] = ['range' => ['timestamp' => $range]];
        }

        $sort = [['timestamp' => ['order' => $request->get('sort', 'desc')]]];

        $results = $this->es->boolSearch(
            indexName: $indexName,
            filter: $filters,
            size: $size,
            from: $from,
            sort: $sort
        );

        return response()->json([
            'total'   => $results['hits']['total']['value'],
            'per_page' => $size,
            'page'    => $request->get('page', 1),
            'data'    => collect($results['hits']['hits'])->pluck('_source'),
        ]);
    }

    /**
     * بحث جغرافي — إيجاد الرحلات القريبة من نقطة معينة.
     * GET /api/search/rides/nearby?lat=30.04&lon=31.23&distance=5km
     */
    public function nearby(Request $request): JsonResponse
    {
        $request->validate([
            'lat'      => 'required|numeric|between:-90,90',
            'lon'      => 'required|numeric|between:-180,180',
            'distance' => 'sometimes|string|regex:/^\d+(km|mi|m)$/',
            'status'   => 'sometimes|string',
        ]);

        $extraFilters = [];
        if ($request->filled('status')) {
            $extraFilters[] = ['term' => ['status' => $request->status]];
        }

        $results = $this->es->geoDistanceSearch(
            indexName: config('elasticsearch.indices.rides'),
            geoField: 'pickup_location',
            lat: (float) $request->lat,
            lon: (float) $request->lon,
            distance: $request->get('distance', '5km'),
            extraFilters: $extraFilters,
            size: (int) $request->get('per_page', 10)
        );

        $hits = collect($results['hits']['hits'])->map(function ($hit) {
            return array_merge($hit['_source'], [
                'distance_km' => $hit['fields']['distance_km'][0] ?? null,
            ]);
        });

        return response()->json([
            'total' => $results['hits']['total']['value'],
            'data'  => $hits,
        ]);
    }

    /**
     * إحصائيات الرحلات باستخدام aggregations.
     * GET /api/search/rides/stats
     */
    public function stats(Request $request): JsonResponse
    {
        $query = [];
        if ($request->filled('date_from') || $request->filled('date_to')) {
            $range = [];
            if ($request->filled('date_from')) {
                $range['gte'] = $request->date_from;
            }
            if ($request->filled('date_to')) {
                $range['lte'] = $request->date_to;
            }
            $query = ['range' => ['timestamp' => $range]];
        }

        $results = $this->es->aggregate(
            indexName: config('elasticsearch.indices.rides'),
            aggs: [
                'by_status' => [
                    'terms' => ['field' => 'status', 'size' => 10],
                ],
                'avg_price' => [
                    'avg' => ['field' => 'price'],
                ],
                'total_revenue' => [
                    'sum' => ['field' => 'price'],
                ],
                'max_price' => [
                    'max' => ['field' => 'price'],
                ],
                'min_price' => [
                    'min' => ['field' => 'price'],
                ],
                'rides_over_time' => [
                    'date_histogram' => [
                        'field'             => 'timestamp',
                        'calendar_interval' => $request->get('interval', 'day'),
                        'format'            => 'yyyy-MM-dd',
                    ],
                ],
                'revenue_over_time' => [
                    'date_histogram' => [
                        'field'             => 'timestamp',
                        'calendar_interval' => $request->get('interval', 'day'),
                        'format'            => 'yyyy-MM-dd',
                    ],
                    'aggs' => [
                        'daily_revenue' => ['sum' => ['field' => 'price']],
                    ],
                ],
            ],
            query: $query
        );

        $aggs = $results['aggregations'];

        return response()->json([
            'total_rides'   => $results['hits']['total']['value'],
            'avg_price'     => round($aggs['avg_price']['value'] ?? 0, 2),
            'total_revenue' => round($aggs['total_revenue']['value'] ?? 0, 2),
            'max_price'     => $aggs['max_price']['value'] ?? 0,
            'min_price'     => $aggs['min_price']['value'] ?? 0,
            'by_status'     => collect($aggs['by_status']['buckets'])->mapWithKeys(fn($b) => [$b['key'] => $b['doc_count']]),
            'rides_over_time' => collect($aggs['rides_over_time']['buckets'])->map(fn($b) => [
                'date'  => $b['key_as_string'],
                'count' => $b['doc_count'],
            ]),
            'revenue_over_time' => collect($aggs['revenue_over_time']['buckets'])->map(fn($b) => [
                'date'    => $b['key_as_string'],
                'revenue' => round($b['daily_revenue']['value'], 2),
            ]),
        ]);
    }

    /**
     * Paginate large result sets efficiently using search_after.
     * GET /api/search/rides/scroll?after_timestamp=...&after_id=...
     */
    public function scroll(Request $request): JsonResponse
    {
        $searchAfterValues = null;

        if ($request->filled('after_timestamp') && $request->filled('after_id')) {
            $searchAfterValues = [$request->after_timestamp, $request->after_id];
        }

        $results = $this->es->searchAfter(
            indexName: config('elasticsearch.indices.rides'),
            query: ['match_all' => new \stdClass()],
            sort: [
                ['timestamp' => ['order' => 'desc']],
                ['ride_id'   => ['order' => 'desc']],
            ],
            searchAfterValues: $searchAfterValues,
            size: (int) $request->get('per_page', 10)
        );

        $hits = collect($results['hits']['hits']);
        $lastHit = $hits->last();

        return response()->json([
            'total' => $results['hits']['total']['value'],
            'data'  => $hits->pluck('_source'),
            'next_cursor' => $lastHit ? [
                'after_timestamp' => $lastHit['sort'][0] ?? null,
                'after_id'        => $lastHit['sort'][1] ?? null,
            ] : null,
        ]);
    }

    /**
     * معلومات cluster health وإحصائيات الـ index.
     * GET /api/search/rides/health
     */
    public function health(): JsonResponse
    {
        return response()->json([
            'cluster' => $this->es->clusterHealth(),
            'index'   => $this->es->indexStats(config('elasticsearch.indices.rides')),
        ]);
    }
}
