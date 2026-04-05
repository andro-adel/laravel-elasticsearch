<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Elasticsearch Host Configuration
    |--------------------------------------------------------------------------
    | نستخدم config() بدل env() مباشرة لدعم php artisan config:cache
    */
    'host' => env('ELASTICSEARCH_HOST', 'localhost'),
    'port' => env('ELASTICSEARCH_PORT', 9200),
    'scheme' => env('ELASTICSEARCH_SCHEME', 'http'),

    /*
    |--------------------------------------------------------------------------
    | Authentication
    |--------------------------------------------------------------------------
    | Basic Auth للـ Elasticsearch (مطلوب في Production)
    */
    'username' => env('ELASTICSEARCH_USERNAME', ''),
    'password' => env('ELASTICSEARCH_PASSWORD', ''),

    /*
    |--------------------------------------------------------------------------
    | API Key Authentication (بديل لـ Basic Auth)
    |--------------------------------------------------------------------------
    */
    'api_key' => env('ELASTICSEARCH_API_KEY', ''),

    /*
    |--------------------------------------------------------------------------
    | SSL/TLS Configuration
    |--------------------------------------------------------------------------
    */
    'ssl_verify'  => env('ELASTICSEARCH_SSL_VERIFY', false),
    'ca_cert'     => env('ELASTICSEARCH_CA_CERT', ''),

    /*
    |--------------------------------------------------------------------------
    | Index Prefix
    |--------------------------------------------------------------------------
    | مفيد لتمييز بيئات مختلفة على نفس الـ cluster
    | staging_rides / production_rides
    */
    'index_prefix' => env('ELASTICSEARCH_INDEX_PREFIX', ''),

    /*
    |--------------------------------------------------------------------------
    | Index Names
    |--------------------------------------------------------------------------
    */
    'indices' => [
        'rides'   => env('ELASTICSEARCH_INDEX_PREFIX', '') . 'rides',
        'drivers' => env('ELASTICSEARCH_INDEX_PREFIX', '') . 'drivers',
        'logs'    => env('ELASTICSEARCH_INDEX_PREFIX', '') . 'logs',
    ],

    /*
    |--------------------------------------------------------------------------
    | Index Default Settings
    |--------------------------------------------------------------------------
    | الإعدادات الافتراضية للـ index الجديدة
    */
    'index_settings' => [
        'number_of_shards'   => env('ELASTICSEARCH_SHARDS', 1),
        'number_of_replicas' => env('ELASTICSEARCH_REPLICAS', 0),
        'refresh_interval'   => env('ELASTICSEARCH_REFRESH_INTERVAL', '1s'),
        'max_result_window'  => 50000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Connection Settings
    |--------------------------------------------------------------------------
    */
    'retries'          => env('ELASTICSEARCH_RETRIES', 2),
    'timeout'          => env('ELASTICSEARCH_TIMEOUT', 30),
    'connect_timeout'  => env('ELASTICSEARCH_CONNECT_TIMEOUT', 5),

];
