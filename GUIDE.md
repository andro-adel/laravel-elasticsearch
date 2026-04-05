# 📘 دليل المشروع الشامل — Laravel + Elasticsearch

> **المشروع**: نظام رحلات (Uber-like) يستخدم Laravel كـ Backend وElasticsearch كمحرك بحث وتحليل
> **الهدف**: تطبيق أفضل الممارسات الاحترافية لـ Elasticsearch وKibana في بيئة إنتاج حقيقية

---

## 📦 إصدارات المشروع

| الأداة                      | الإصدار | الملاحظة                |
| --------------------------- | ------- | ----------------------- |
| PHP                         | 8.3     | أحدث إصدار stable       |
| Laravel Framework           | v13.2.0 | أحدث إصدار              |
| elasticsearch/elasticsearch | v8.19.0 | ⚠️ namespace تغير من v7 |
| elastic/transport           | v8.11.0 | HTTP transport layer    |
| guzzlehttp/guzzle           | 7.10.0  | HTTP client             |
| phpunit/phpunit             | 12.5.14 | Testing framework       |

> **⚠️ تنبيه مهم**: في v8+ تغيّر الـ namespace من `Elasticsearch\ClientBuilder` إلى `Elastic\Elasticsearch\ClientBuilder`
> الكود القديم كان غلط وتم تصحيحه في هذا المشروع

---

## 🏗️ هيكل المشروع

```
laravel-elasticsearch/
├── app/
│   ├── Console/Commands/
│   │   ├── ElasticSetup.php               ← إعداد كامل (DB + ES indices + بيانات)
│   │   ├── CreateElasticsearchIndex.php   ← إنشاء index بالـ mapping الصحيح
│   │   └── ReindexRides.php               ← bulk sync من DB لـ Elasticsearch
│   ├── Events/
│   │   ├── RideCreated.php                ← عند إنشاء رحلة جديدة
│   │   ├── RideUpdated.php                ← عند تحديث بيانات رحلة
│   │   └── RideDeleted.php                ← عند حذف رحلة
│   ├── Http/Controllers/
│   │   └── RideSearchController.php       ← endpoints البحث (search, nearby, stats, scroll)
│   ├── Listeners/
│   │   ├── SendRideToElasticsearch.php    ← index جديدة عند الإنشاء
│   │   ├── UpdateRideInElasticsearch.php  ← تحديث document عند التعديل
│   │   └── DeleteRideFromElasticsearch.php ← حذف document عند الحذف
│   ├── Models/
│   │   ├── Driver.php
│   │   ├── Ride.php
│   │   └── User.php
│   ├── Providers/
│   │   └── AppServiceProvider.php         ← singleton + Event listeners registration
│   └── Services/
│       └── ElasticsearchService.php       ← الخدمة الرئيسية (CRUD, Search, Geo, Aggs)
├── config/
│   └── elasticsearch.php                  ← إعدادات ES منفصلة (مش في env مباشرة)
├── database/
│   ├── factories/
│   │   ├── UserFactory.php
│   │   ├── DriverFactory.php
│   │   └── RideFactory.php
│   ├── migrations/
│   │   ├── create_users_table.php
│   │   ├── create_rides_table.php
│   │   └── create_drivers_table.php
│   └── seeders/
│       └── DatabaseSeeder.php
├── elastic-infra/
│   └── docker-compose.yml                 ← Elasticsearch + Kibana + Logstash (standalone)
└── routes/
    └── api.php                            ← API routes (search endpoints)
```

---

## 🔧 ملف `config/elasticsearch.php`

### ليه بنعمل ملف config منفصل؟

```php
// ❌ الطريقة الغلط (الكود القديم)
$this->client = ClientBuilder::create()
    ->setHosts([env('ELASTICSEARCH_HOST') . ':' . env('ELASTICSEARCH_PORT')])
    ->build();
```

**المشكلة**: استخدام `env()` مباشرة في الكود بيكسر `php artisan config:cache` وبيخلي الإعدادات غير قابلة للـ caching. Laravel بيقرأ الـ `.env` مرة واحدة بس لما تعمل `config:cache`.

```php
// ✅ الطريقة الصح
$this->client = ClientBuilder::create()
    ->setHosts([config('elasticsearch.host') . ':' . config('elasticsearch.port')])
    ->build();
```

**الفائدة**: الإعدادات مجمعة في مكان واحد، قابلة للـ caching، وسهلة التغيير حسب البيئة.

---

## ⚡ ملف `app/Services/ElasticsearchService.php`

### الـ Service Pattern — ليه بنعمل service منفصلة؟

بدل ما نكتب كود ES في كل Controller أو Listener، بنعمل service واحدة فيها كل العمليات. الفوائد:

- **DRY (Don't Repeat Yourself)**: منكتبش نفس الكود في أماكن كتير
- **Testability**: نقدر نعمل mock للـ service في الاختبارات
- **Maintainability**: لو تغير API الـ ES بنغير في مكان واحد بس

### Dependency Injection — ليه بدل `new ElasticsearchService()`؟

```php
// ❌ الطريقة الغلط (الكود القديم في الـ Listener)
$es = new ElasticsearchService();

// ✅ الطريقة الصح
public function __construct(private ElasticsearchService $es) {}
```

**السبب**: لما بنستخدم `new`، مش بنستفيد من Laravel's IoC Container. مع الـ DI:

- Laravel بيحقن الـ instance تلقائياً
- لو سجلناها كـ singleton في AppServiceProvider، نفس الـ instance بتتاستخدم في كل الكود (توفير resources)
- في الاختبارات، نقدر نعمل `app()->bind(ElasticsearchService::class, MockService::class)` بسهولة

### Singleton Registration في AppServiceProvider — ليه؟

```php
// في AppServiceProvider::register()
$this->app->singleton(ElasticsearchService::class, function ($app) {
    return new ElasticsearchService();
});
```

**السبب**: الاتصال بـ Elasticsearch (فتح TCP connection) مكلف. الـ singleton بيضمن إن الـ connection بيتفتح مرة واحدة بس طول عمر الـ request، مش في كل مرة تستخدم الـ service.

---

## 🗺️ الـ Mapping والـ Index Settings

### Index Settings — ليه بنحدد shards وreplicas؟

```json
{
    "settings": {
        "number_of_shards": 3,
        "number_of_replicas": 1,
        "refresh_interval": "1s",
        "index": {
            "max_result_window": 50000
        }
    }
}
```

| الإعداد              | القيمة | السبب                                 |
| -------------------- | ------ | ------------------------------------- |
| `number_of_shards`   | 3      | توزيع البيانات على 3 shards للأداء    |
| `number_of_replicas` | 1      | نسخة احتياطية واحدة لكل shard         |
| `refresh_interval`   | 1s     | كل ثانية يصبح الـ document قابل للبحث |
| `max_result_window`  | 50000  | الحد الأقصى للـ from+size في البحث    |

> **⚠️ مهم**: عدد الـ shards يُحدد عند إنشاء الـ index ومش ممكن تغيره بعد كده! لازم تخطط صح من البداية.
> **قاعدة**: كل shard حجمه 10-50GB هو الأمثل

### Dynamic Mapping — ليه بنعمل `strict`؟

```json
{
    "mappings": {
        "dynamic": "strict"
    }
}
```

- **`true` (الافتراضي)**: ES بيضيف أي field جديدة تلقائياً. في Production ده خطر!
    - ممكن تبعت field غلط بالغلط ويتضاف في الـ index
    - الـ mapping بتتضخم بدون قصد
- **`strict`**: لو بعت field مش معرفة في الـ mapping، ES بيرفض الـ document وبيرجع error
    - بيحميك من البيانات الغلط
    - بيخليك واعي بكل field في الـ index

### Multi-fields — ليه نفس الـ field بيتعمل بطريقتين؟

```json
"status": {
  "type": "text",
  "fields": {
    "keyword": {
      "type": "keyword"
    }
  }
}
```

- **`text`**: يتحلل ويتقسم لـ tokens للبحث النصي الكامل (full-text search)
    - مثال: "in progress" يصبح ["in", "progress"] → تقدر تبحث بـ "progress"
- **`keyword`**: بيتخزن كما هو للـ exact match والـ aggregations والـ sorting
    - مثال: `terms` aggregation على `status.keyword` → عدد الرحلات لكل status

---

## 📥 الـ Events والـ Listeners (Event-Driven Architecture)

### ليه بنستخدم Events بدل ما نكتب الكود مباشرة؟

```
Ride::create() → event(new RideCreated($ride)) → [
    SendRideToElasticsearch::class (queued),
    SendNotificationToDriver::class (queued),
    UpdateRideStatistics::class (queued)
]
```

**السبب (Separation of Concerns)**:

- الـ RideController مسؤول بس عن استقبال الـ request وحفظ البيانات في DB
- الـ Listener مسؤول بس عن إرسال البيانات لـ ES
- لو بكره عايز تضيف خطوة تانية (إرسال إشعار، تحديث إحصائيات)، بتضيف Listener جديد من غير ما تمس الـ Controller

### `ShouldQueue` — ليه الـ Listener يكون queued؟

```php
class SendRideToElasticsearch implements ShouldQueue
```

**السبب**: لو الـ Listener شغال sync (مش queued):

- الـ user بيستنى لحد ما ES يستقبل الـ document ← بطيء
- لو ES وقع، الـ request كلها بتفشل ← مشكلة كبيرة

مع الـ Queue:

- الـ request بتكمل فوراً وبترجع response للـ user
- الـ queue worker بيشتغل في background ويبعت البيانات لـ ES
- لو ES فاشل، الـ job بيترى تاني بعد وقت (retry)

### `indexExists()` — ليه لازم نتحقق قبل إنشاء الـ index؟

```php
// ❌ الكود القديم
$es->createIndex('rides', [...]);  // هيـthrow exception لو الـ index موجود

// ✅ الكود الجديد
if (!$es->indexExists('rides')) {
    $es->createIndex('rides', [...]);
}
```

**السبب**: الـ index بيتخلق مرة واحدة بس. لو كل Listener بيحاول يخلق الـ index، ثاني مرة هترجع exception وهيفشل الـ job.

---

## 📤 الـ Bulk Indexing — ليه مش بنبعت document ورا document؟

```php
// ❌ بطيء (N HTTP requests)
foreach ($rides as $ride) {
    $es->addDocument('rides', $ride->id, $data);
}

// ✅ سريع (1 HTTP request)
$es->bulkIndex('rides', $ridesData);
```

**السبب**: كل HTTP request ليه overhead (فتح connection، headers، handshake). لو عندك 10,000 رحلة:

- الطريقة القديمة: 10,000 HTTP request
- الـ Bulk: 1 HTTP request يحمل 10,000 document

الفرق في السرعة: **10x - 100x أسرع**.

---

## 🔍 أنواع البحث في المشروع

### 1. Bool Query — الأساس في كل بحث معقد

```php
// المنطق: (يلبي الشرط A) AND (يلبي الشرط B) AND (NOT الشرط C)
$query = [
    'bool' => [
        'must'    => [...],   // لازم يطابق (يأثر في الـ score)
        'filter'  => [...],   // لازم يطابق (ما بيأثرش في الـ score - أسرع)
        'should'  => [...],   // أحسن لو يطابق (يرفع الـ score)
        'must_not' => [...],  // لازم ما يطابقش
    ]
]
```

> **مهم**: الـ `filter` أسرع من الـ `must` لأنه ما بيحسبش الـ relevance score، وبيتـcached تلقائياً من Elasticsearch

### 2. Geo Distance Query — إيجاد الـ drivers القريبين

```php
// إيجاد كل الرحلات في دائرة 5km من نقطة معينة
$query = [
    'geo_distance' => [
        'distance' => '5km',
        'pickup_location' => ['lat' => 30.0444, 'lon' => 31.2357]
    ]
]
```

**الاستخدام**: لما user يطلب Uber، بنبحث عن الـ drivers اللي على بعد 5km منه.
الـ `geo_point` type في الـ mapping هو اللي بيخلي ده ممكن.

### 3. Aggregations — التحليل والإحصائيات

```php
// عدد الرحلات بكل status + متوسط السعر
$aggs = [
    'rides_by_status' => [
        'terms' => ['field' => 'status.keyword']
    ],
    'average_price' => [
        'avg' => ['field' => 'price']
    ],
    'revenue_over_time' => [
        'date_histogram' => [
            'field' => 'timestamp',
            'calendar_interval' => 'day'
        ]
    ]
]
```

**الاستخدام**: لوحة تحكم Kibana اللي بتعرض:

- كم رحلة `completed` و`cancelled` و`in_progress`
- متوسط سعر الرحلة
- الإيراد اليومي على شكل chart

### 4. Search After — الـ Pagination الصحيح للبيانات الكبيرة

```php
// ❌ from/size (مشكلة عند البيانات الكبيرة)
['from' => 10000, 'size' => 10]  // ES بيجيب أول 10010 document ثم بيرمي أول 10000!

// ✅ search_after (كفء مهما كانت البيانات)
['search_after' => [$lastTimestamp, $lastId], 'size' => 10, 'sort' => [...]]
```

**السبب**: `from/size` عند صفحات كبيرة بيستهلك memory كبيرة جداً على ES. `search_after` بيجيب البيانات التالية بكفاءة دائماً.

---

## 🔄 Artisan Commands

### `elastic:create-index` — إنشاء الـ index بالإعدادات الصحيحة

```bash
php artisan elastic:create-index rides
php artisan elastic:create-index rides --force  # لو الـ index موجود يحذفه ويعيد إنشاءه
```

**الاستخدام**: لما تنشئ بيئة جديدة (staging, production) تعمل الـ index مرة واحدة بالـ mapping الصح.

### `elastic:reindex` — مزامنة البيانات الموجودة في DB

```bash
php artisan elastic:reindex
php artisan elastic:reindex --chunk=500  # بيبعت 500 record في كل batch
```

**الاستخدام**:

- لما تنشئ الـ index لأول مرة وعندك بيانات قديمة في DB
- لما تغير الـ mapping وتحتاج تعيد الـ indexing

---

## 🛡️ الأمان والـ Authentication

### التوثيق مع Elasticsearch

```php
// في config/elasticsearch.php
'username' => env('ELASTICSEARCH_USERNAME', ''),
'password' => env('ELASTICSEARCH_PASSWORD', ''),

// في ElasticsearchService.php
if (config('elasticsearch.username')) {
    $builder->setBasicAuthentication(
        config('elasticsearch.username'),
        config('elasticsearch.password')
    );
}
```

**في الـ Production**: Elasticsearch دايماً يكون محتاج authentication. من غير authentication، أي حد على نفس الـ network يقدر يقرأ ويحذف بياناتك!

### SSL/TLS

```php
if (config('elasticsearch.ssl_verify')) {
    $builder->setSSLVerification(config('elasticsearch.ca_cert'));
} else {
    $builder->setSSLVerification(false);  // للـ development فقط!
}
```

---

## 🏭 الـ Factories والـ Seeders

### RideFactory — ليه بنعمل Factory؟

```php
// بدل ما تكتب بيانات test يدوياً في كل test
$ride = Ride::factory()->create();

// أو بيانات محددة
$ride = Ride::factory()->create(['status' => 'completed', 'price' => 50.0]);

// أو batch
Ride::factory()->count(100)->create();  // 100 رحلة للاختبار
```

**الاستخدام**:

- في الاختبارات: كل test محتاجة بيانات
- في الـ Seeder: لملء DB ببيانات تجريبية

---

## 🧪 الاختبارات

### ليه بنعمل Mock للـ Elasticsearch Client؟

```php
// في الاختبار
$mockClient = Mockery::mock(Client::class);
$mockClient->shouldReceive('index')->once()->andReturn(['result' => 'created']);

// بدل ما نتصل بـ ES الحقيقي (ممكن ما يكونش موجود في بيئة CI/CD)
app()->instance(ElasticsearchService::class, new ElasticsearchService($mockClient));
```

**السبب**:

- الاختبارات لازم تكون سريعة ومستقلة
- الـ ES قد لا يكون موجوداً في بيئة الـ CI/CD
- بنختبر الـ logic مش الـ ES نفسه

---

## 🌐 الـ API Routes

```
GET    /api/rides                     ← جلب كل الرحلات
POST   /api/rides                     ← إنشاء رحلة جديدة
GET    /api/rides/{id}                ← جلب رحلة محددة
PUT    /api/rides/{id}                ← تحديث رحلة
DELETE /api/rides/{id}                ← حذف رحلة

GET    /api/search/rides              ← بحث في الرحلات
GET    /api/search/rides/nearby       ← رحلات قريبة (geo search)
GET    /api/search/rides/stats        ← إحصائيات (aggregations)
GET    /api/search/rides/available-drivers ← drivers متاحين قريبين
```

---

## 🔄 تدفق البيانات في المشروع

```
User Request
    ↓
RideController::store()
    ↓
Ride::create() → saves to SQLite/MySQL
    ↓
event(new RideCreated($ride))
    ↓
Queue (database/redis)
    ↓
SendRideToElasticsearch::handle()
    ↓
ElasticsearchService::addDocument()
    ↓
Elasticsearch Index 'rides'
    ↓
Kibana Dashboard (real-time visualization)
```

---

## 📊 Index Lifecycle Management (ILM)

الـ ILM بيساعدك تدير دورة حياة الـ index تلقائياً:

```
Hot Phase  → بيانات جديدة، بحث سريع     (أحدث 30 يوم)
Warm Phase → بيانات أقل استخداماً       (30-90 يوم)
Cold Phase → بيانات تاريخية             (90-365 يوم)
Delete Phase → حذف تلقائي              (بعد سنة)
```

```bash
# تفعيل ILM في Kibana:
# Stack Management → Index Lifecycle Management → Create Policy
```

---

## 🐳 Docker Setup للمشروع

المشروع بيشتغل مع:

```yaml
services:
    elasticsearch:
        image: elasticsearch:8.x
        ports: ["9200:9200"]

    kibana:
        image: kibana:8.x
        ports: ["5601:5601"]

    laravel:
        # PHP 8.3 + Laravel 13
        environment:
            ELASTICSEARCH_HOST: elasticsearch
            ELASTICSEARCH_PORT: 9200
```

---

## 📝 Variables المطلوبة في `.env`

```env
# Elasticsearch
ELASTICSEARCH_HOST=localhost
ELASTICSEARCH_PORT=9200
ELASTICSEARCH_USERNAME=elastic
ELASTICSEARCH_PASSWORD=your_password
ELASTICSEARCH_INDEX_PREFIX=app
ELASTICSEARCH_SSL_VERIFY=false

# Kibana
KIBANA_HOST=localhost
KIBANA_PORT=5601
```
