# دليل Kibana العملي الشامل — من الصفر للاحتراف

> **المشروع**: نظام رحلات (Rides System) — Laravel + Elasticsearch + Kibana
> **البيئة**: Docker — Elasticsearch :9200 — Kibana :5601
> **البيانات**: `rides` index + `logs` index (يتم إنشاؤهم عبر `php artisan elastic:setup`)

---

## البداية — شغّل الأمر ده الأول

```bash
php artisan elastic:setup --rides=2000 --days=30
```

هيعمل كل حاجه: DB migrations + users/drivers/rides + Elasticsearch indices + logs
بعد ما يخلص، روح على: **http://localhost:5601**

---

## الفهرس

1. [Data Views — ربط Kibana بالبيانات](#1-data-views)
2. [Discover — استكشاف البيانات](#2-discover)
3. [KQL — لغة الاستعلام بالتفصيل](#3-kql)
4. [Dev Tools — تشغيل ES Queries مباشرة](#4-dev-tools)
5. [Visualizations — رسم البيانات](#5-visualizations)
6. [Dashboards — لوحة التحكم الكاملة](#6-dashboards)
7. [Logs — تحليل اللوجات](#7-logs)
8. [Alerts — التنبيهات التلقائية](#8-alerts)
9. [Maps — الخرائط الجغرافية](#9-maps)
10. [Machine Learning — اكتشاف الأنماط](#10-machine-learning)
11. [Canvas — التقارير المخصصة](#11-canvas)
12. [Security — RBAC وإدارة الصلاحيات](#12-security)
13. [ILM — دورة حياة الـ Index](#13-ilm)
14. [نصائح الإنتاج](#14-production-tips)

---

## 1. Data Views

### ما هو Data View؟

Data View هو الرابط بين Kibana وبين index أو مجموعة indices في Elasticsearch.
بدون Data View، Kibana مش هيشوف بياناتك.

### إنشاء Data View لـ Rides

**المسار**: `Stack Management` (الأيقونة السفلية يسار) ← `Kibana` ← `Data Views` ← `Create data view`

```
Name:          rides
Index pattern: rides
Timestamp:     timestamp
```

اضغط **Save data view to Kibana**.

### إنشاء Data View لـ Logs

```
Name:          app-logs
Index pattern: logs
Timestamp:     @timestamp
```

### إنشاء Data View يجمع الاتنين (Advanced)

لو عايز تشوف rides وlogs مع بعض:
```
Name:          all-data
Index pattern: rides,logs
```
أو باستخدام wildcard:
```
Index pattern: rides*
```

### ليه Data View مهم؟

- **Time Filter**: Kibana بيستخدم الـ timestamp field للـ date range selector
- **Field Types**: Kibana بيعرف نوع كل field (keyword/text/geo_point/date)
- **Runtime Fields**: تقدر تضيف fields محسوبة بدون ما تغير الـ mapping

### Runtime Field (مثال عملي)

في الـ Data View بتاع `rides`، اضغط **Add field**:

```
Name:     price_category
Type:     keyword
Script:
  if (doc['price'].value < 50)  { emit('cheap') }
  else if (doc['price'].value < 150) { emit('medium') }
  else { emit('expensive') }
```

الـ field ده هيظهر في Discover وVisualizations بدون ما تعدّل الـ index.

---

## 2. Discover

### واجهة Discover

**المسار**: `Discover` (أيقونة الكمبوتر في الشريط الجانبي)

الواجهة مكونة من:
- **Time Picker** (أعلى يمين): اختار الفترة الزمنية
- **Search Bar**: كتابة KQL queries
- **Field List** (يسار): كل الـ fields في الـ index
- **Documents Panel** (وسط): النتائج
- **Histogram** (أعلى): توزيع البيانات على الوقت

### الخطوات الأولى

**Step 1**: اختار `rides` من الـ Data View dropdown (أعلى يسار)

**Step 2**: غير الـ Time Range
- اضغط على الـ time picker (أعلى يمين)
- اختار `Last 30 days`
- أو custom range: `now-30d` to `now`

**Step 3**: شوف الـ histogram
- كل bar = عدد الرحلات في فترة معينة
- hover على أي bar تشوف الـ count

### إضافة Columns

افتراضياً Kibana بيعرض `_source` كله. عشان تنظم العرض:

1. في قائمة الـ Fields على اليسار، ابحث عن `status`
2. اضغط `+` جنب الـ field
3. كرر مع: `price`, `driver_id`, `user_id`, `timestamp`
4. النتيجة: جدول منظم بدل الـ JSON الكامل

### Field Statistics

اضغط على أي field في القائمة الجانبية:
- **`status`**: تشوف توزيع الـ completed/cancelled/in_progress/pending
- **`price`**: تشوف min/max/avg/median
- **`driver_id`**: تشوف أكتر الـ drivers شغلاً

### Save Search

بعد ما تعمل فلتر مهم، اضغط **Save** (أعلى) وسميه مثلاً `Cancelled Rides Last Week`
هتلاقيه في Dashboard بعدين.

---

## 3. KQL

KQL (Kibana Query Language) هي اللغة اللي بتكتبها في Search Bar في Discover.
أسهل بكتير من Query DSL وبتشتغل على الـ fields بالاسم مباشرةً.

### 3.1 المقارنة البسيطة

```kql
# جميع الرحلات المكتملة
status: completed

# جميع الرحلات الملغية
status: cancelled

# رحلات بسعر أعلى من 100 جنيه
price > 100

# رحلات بسعر بين 50 و 150
price >= 50 and price <= 150

# رحلات السائق رقم 5
driver_id: "5"

# رحلات المستخدم رقم 12
user_id: "12"
```

### 3.2 AND / OR / NOT

```kql
# رحلات مكتملة بسعر أعلى من 100
status: completed and price > 100

# رحلات ملغية أو معلقة
status: cancelled or status: pending

# كل الرحلات ماعدا المكتملة
not status: completed

# رحلات السائق 3 المكتملة بسعر أعلى من 50
driver_id: "3" and status: completed and price > 50

# رحلات مش في طور التنفيذ ومش معلقة
not (status: in_progress or status: pending)
```

### 3.3 Wildcards

```kql
# لو عندك field نصي، تقدر تبحث جزئي
# (مش بيشتغل على keyword fields بكفاءة، أحسن تستخدم على text fields)
message: *cancelled*

# بحث في الـ logs عن أي رسالة فيها كلمة "ride"
message: *ride*

# بحث عن events تبدأ بـ "ride."
event: ride.*
```

### 3.4 Range Queries

```kql
# رحلات في نطاق سعري محدد
price >= 50 and price <= 200

# رحلات في تاريخ محدد (بيشتغل مع time filter أحسن)
timestamp >= "2026-03-01" and timestamp <= "2026-03-31"

# رحلات آخر 7 أيام (استخدم Time Picker بدلاً من ده)
timestamp >= now-7d
```

### 3.5 Nested وMulti-value Fields

```kql
# في الـ logs index — فلترة حسب الـ event
event: "ride.created"

# فلترة حسب HTTP status code
status_code: 500

# طلبات فاشلة (400+)
status_code >= 400

# فلترة حسب level
level: error

# errors في channel معين
level: error and channel: "elasticsearch"
```

### 3.6 Exists Query

```kql
# documents عندها field معين موجود
price: *

# documents عندها ride_id (يعني في الـ logs اللي مرتبطة برحلة)
ride_id: *

# documents مفيهاش error field
not error: *
```

### 3.7 أمثلة مركبة من بياناتنا

```kql
# رحلات غالية ومكتملة في آخر أسبوع
status: completed and price > 150

# رحلات السائق 5 الملغية
driver_id: "5" and status: cancelled

# logs الـ errors في الـ elasticsearch channel
level: error and channel: "elasticsearch"

# HTTP requests الفاشلة
channel: "http" and status_code >= 400

# payment events
event: "payment.processed"

# رحلات بسعر صفر (رحلات ملغية قبل البدء)
price: 0

# logs اللي فيها ride_id محدد
ride_id: "42"

# HTTP requests بطيئة (أكتر من 200ms)
channel: "http" and duration_ms > 200

# errors مش في HTTP
level: error and not channel: "http"
```

### 3.8 الفرق بين KQL وـ Lucene

Kibana بيدعم KQL (الافتراضي) و Lucene. الفرق:

| | KQL | Lucene |
|---|---|---|
| AND | `and` | `AND` أو `+` |
| OR | `or` | `OR` |
| NOT | `not` | `NOT` أو `-` |
| Range | `price > 100` | `price:[100 TO *]` |
| Wildcard | `status: comp*` | `status:comp*` |

**نصيحة**: استخدم KQL دايماً، أسهل وأوضح.

---

## 4. Dev Tools

### فتح Dev Tools

**المسار**: `Dev Tools` (أيقونة الـ wrench في أسفل الشريط الجانبي)

الواجهة فيها:
- **Console** (يسار): تكتب الـ queries
- **Output** (يمين): النتيجة

الـ shortcut لتنفيذ query: `Ctrl+Enter` (أو `Cmd+Enter` على Mac)

### 4.1 أساسيات Elasticsearch API

```json
// معلومات الـ cluster
GET /

// صحة الـ cluster
GET _cluster/health

// قائمة كل الـ indices
GET _cat/indices?v

// معلومات الـ rides index
GET rides/_stats

// الـ mapping الحالي
GET rides/_mapping

// الـ settings الحالية
GET rides/_settings
```

### 4.2 استعلامات البحث الأساسية

```json
// جلب أول 10 documents
GET rides/_search
{
  "size": 10,
  "query": { "match_all": {} }
}

// بحث عن رحلات مكتملة
GET rides/_search
{
  "query": {
    "term": { "status": "completed" }
  }
}

// بحث بـ range للسعر
GET rides/_search
{
  "query": {
    "range": {
      "price": { "gte": 100, "lte": 200 }
    }
  }
}

// عدد الـ documents في الـ index
GET rides/_count
```

### 4.3 Bool Query — أهم query في Elasticsearch

```json
// رحلات مكتملة بسعر > 100 من السائق 5
GET rides/_search
{
  "query": {
    "bool": {
      "must": [
        { "term": { "driver_id": "5" } }
      ],
      "filter": [
        { "term":  { "status": "completed" } },
        { "range": { "price": { "gte": 100 } } }
      ]
    }
  }
}
```

**الفرق بين must وfilter**:
- `must`: يأثر على الـ relevance score (أبطأ قليلاً)
- `filter`: لا يأثر على الـ score + يتم cache نتيجته (أسرع)
- استخدم `filter` دايماً مع الـ exact values (terms, range, dates)

### 4.4 Aggregations — الإحصائيات

```json
// عدد الرحلات حسب الـ status
GET rides/_search
{
  "size": 0,
  "aggs": {
    "by_status": {
      "terms": { "field": "status" }
    }
  }
}

// متوسط السعر وإجمالي الإيراد
GET rides/_search
{
  "size": 0,
  "aggs": {
    "avg_price":      { "avg": { "field": "price" } },
    "total_revenue":  { "sum": { "field": "price" } },
    "max_price":      { "max": { "field": "price" } },
    "min_price":      { "min": { "field": "price" } }
  }
}

// إيراد يومي خلال آخر 30 يوم
GET rides/_search
{
  "size": 0,
  "query": {
    "range": {
      "timestamp": { "gte": "now-30d", "lte": "now" }
    }
  },
  "aggs": {
    "daily_revenue": {
      "date_histogram": {
        "field":             "timestamp",
        "calendar_interval": "day",
        "format":            "yyyy-MM-dd"
      },
      "aggs": {
        "revenue": { "sum": { "field": "price" } },
        "count":   { "value_count": { "field": "ride_id" } }
      }
    }
  }
}

// أكتر 5 سائقين إيراداً
GET rides/_search
{
  "size": 0,
  "query": {
    "term": { "status": "completed" }
  },
  "aggs": {
    "top_drivers": {
      "terms": {
        "field": "driver_id",
        "size":  5,
        "order": { "revenue": "desc" }
      },
      "aggs": {
        "revenue": { "sum": { "field": "price" } }
      }
    }
  }
}

// نسبة الإلغاء حسب الساعة (لاكتشاف أوقات الذروة)
GET rides/_search
{
  "size": 0,
  "aggs": {
    "by_hour": {
      "date_histogram": {
        "field":             "timestamp",
        "calendar_interval": "hour",
        "format":            "HH"
      },
      "aggs": {
        "cancelled": {
          "filter": { "term": { "status": "cancelled" } }
        }
      }
    }
  }
}
```

### 4.5 Geo Distance Query

```json
// رحلات في نطاق 5km من وسط القاهرة
GET rides/_search
{
  "size": 10,
  "query": {
    "bool": {
      "filter": [
        {
          "geo_distance": {
            "distance":         "5km",
            "pickup_location":  { "lat": 30.0444, "lon": 31.2357 }
          }
        }
      ]
    }
  },
  "sort": [
    {
      "_geo_distance": {
        "pickup_location": { "lat": 30.0444, "lon": 31.2357 },
        "order": "asc",
        "unit":  "km"
      }
    }
  ]
}
```

### 4.6 Search After (Pagination الصحيحة)

```json
// الصفحة الأولى
GET rides/_search
{
  "size": 20,
  "query": { "match_all": {} },
  "sort": [
    { "timestamp": "desc" },
    { "ride_id":   "desc" }
  ]
}

// الصفحة التالية: خد الـ sort values من آخر document
// مثال: sort values = ["2026-03-29T10:00:00.000Z", "1500"]
GET rides/_search
{
  "size": 20,
  "query": { "match_all": {} },
  "sort": [
    { "timestamp": "desc" },
    { "ride_id":   "desc" }
  ],
  "search_after": ["2026-03-29T10:00:00.000Z", "1500"]
}
```

### 4.7 queries على الـ Logs Index

```json
// عدد الـ errors في آخر 24 ساعة
GET logs/_search
{
  "size": 0,
  "query": {
    "bool": {
      "filter": [
        { "term":  { "level": "error" } },
        { "range": { "@timestamp": { "gte": "now-24h" } } }
      ]
    }
  }
}

// توزيع الـ log levels
GET logs/_search
{
  "size": 0,
  "aggs": {
    "by_level": {
      "terms": { "field": "level" }
    }
  }
}

// HTTP errors مرتبة حسب الـ endpoint
GET logs/_search
{
  "size": 0,
  "query": {
    "bool": {
      "filter": [
        { "term":  { "channel": "http" } },
        { "range": { "status_code": { "gte": 400 } } }
      ]
    }
  },
  "aggs": {
    "by_url": {
      "terms": { "field": "url", "size": 10 }
    }
  }
}

// متوسط response time لكل endpoint
GET logs/_search
{
  "size": 0,
  "query": {
    "term": { "channel": "http" }
  },
  "aggs": {
    "by_url": {
      "terms": { "field": "url" },
      "aggs": {
        "avg_duration": { "avg":    { "field": "duration_ms" } },
        "p95_duration": { "percentiles": { "field": "duration_ms", "percents": [95] } }
      }
    }
  }
}
```

### 4.8 Index Management عبر Dev Tools

```json
// حذف index
DELETE rides

// إنشاء index بـ mapping
PUT rides
{
  "settings": {
    "number_of_shards":   1,
    "number_of_replicas": 0,
    "refresh_interval":   "1s"
  },
  "mappings": {
    "dynamic": "strict",
    "properties": {
      "ride_id":          { "type": "keyword" },
      "driver_id":        { "type": "keyword" },
      "user_id":          { "type": "keyword" },
      "pickup_location":  { "type": "geo_point" },
      "dropoff_location": { "type": "geo_point" },
      "price":            { "type": "float" },
      "status":           { "type": "keyword" },
      "timestamp":        { "type": "date" },
      "created_at":       { "type": "date" },
      "updated_at":       { "type": "date" }
    }
  }
}

// إضافة field جديد للـ mapping (ممكن تضيف بس مش تحذف)
PUT rides/_mapping
{
  "properties": {
    "distance_km": { "type": "float" }
  }
}

// Reindex (نقل البيانات من index لـ index جديد)
POST _reindex
{
  "source": { "index": "rides" },
  "dest":   { "index": "rides_v2" }
}
```

---

## 5. Visualizations

### فتح Visualizations

**المسار**: `Visualize Library` ← `Create visualization`

### 5.1 Lens — الطريقة الأسهل (ابدأ بيها)

Lens هو الـ editor الجديد — drag & drop، ذكي، بيقترح الـ chart المناسب.

#### مثال: Bar Chart — عدد الرحلات حسب الـ Status

1. اضغط **Create visualization** ← اختار **Lens**
2. من الـ Data View dropdown اختار `rides`
3. في اليسار ستلاقي قائمة الـ Fields
4. **اسحب** `status` للمنطقة الوسطى (الـ X-axis)
5. **اسحب** `ride_id` للـ Y-axis
6. غير الـ function من `Median` لـ `Count`
7. اضغط `Save`، سمي الـ visualization: `Rides by Status`

#### مثال: Line Chart — الإيراد اليومي

1. **Create visualization** ← **Lens**
2. اختار `rides` data view
3. X-axis: `timestamp` (هيتحول تلقائياً لـ Date Histogram)
4. Y-axis: `price` ← function: `Sum`
5. غير الـ chart type (أعلى يسار) لـ `Line`
6. في Break down by: مش محتاج حاجة هنا
7. Save: `Daily Revenue`

#### مثال: Metric — إجمالي الإيراد

1. **Create visualization** ← **Lens**
2. اختار chart type: **Metric**
3. اسحب `price` ← function: `Sum`
4. Add filter: `status: completed`
5. Save: `Total Revenue (Completed)`

#### مثال: Pie Chart — توزيع الـ Status

1. **Create visualization** ← **Lens**
2. Chart type: **Pie**
3. Slice by: `status`
4. Size by: `Count of records`
5. Save: `Rides Status Distribution`

#### مثال: Data Table — أكتر 10 سائقين

1. **Create visualization** ← **Lens**
2. Chart type: **Table**
3. Rows: `driver_id`
4. Metrics: `Count` و `Sum of price`
5. Sort by: `Sum of price` descending
6. Max rows: 10
7. Save: `Top 10 Drivers by Revenue`

### 5.2 TSVB — Time Series Visual Builder

مناسب للـ time series المعقدة والـ annotations.

**المسار**: `Create visualization` ← `TSVB`

#### مثال: إيراد ساعي مع معدل الإلغاء

1. اختار **TSVB**
2. اختار `rides` data view
3. **Panel 1** (إيراد):
   - Aggregation: `Sum`
   - Field: `price`
   - Filter: `status: completed`
   - Label: `Revenue (EGP)`
4. اضغط **+** لإضافة **Panel 2** (إلغاء):
   - Aggregation: `Count`
   - Filter: `status: cancelled`
   - Label: `Cancellations`
   - Y-axis: **Right** (لتجنب التداخل)
5. في **Panel Options** غير الـ Interval لـ `1h`
6. Save: `Revenue vs Cancellations (Hourly)`

### 5.3 Vega — Visualizations المخصصة

Vega بيديك قدرة كاملة لتصميم أي visualization.

```json
{
  "$schema": "https://vega.github.io/schema/vega-lite/v5.json",
  "title": "Rides Price Distribution",
  "data": {
    "url": {
      "%context%": true,
      "index": "rides",
      "body": {
        "aggs": {
          "price_histogram": {
            "histogram": {
              "field":    "price",
              "interval": 25
            }
          }
        },
        "size": 0
      }
    },
    "format": {
      "type":     "json",
      "property": "aggregations.price_histogram.buckets"
    }
  },
  "mark": "bar",
  "encoding": {
    "x": { "field": "key",       "type": "quantitative", "title": "Price (EGP)" },
    "y": { "field": "doc_count", "type": "quantitative", "title": "Count" }
  }
}
```

---

## 6. Dashboards

### إنشاء Dashboard جديد

**المسار**: `Dashboards` ← `Create dashboard`

### بناء Rides Operations Dashboard

#### الخطوة 1: إضافة KPIs (الأرقام الكبيرة فوق)

اضغط **Add panel** ← **Lens** ← Metric:
- **Total Rides**: Count of records (كل الرحلات)
- **Completed Rides**: Count, filter: `status: completed`
- **Total Revenue**: Sum of price, filter: `status: completed`
- **Avg Ride Price**: Average of price, filter: `status: completed`
- **Cancellation Rate**: Calculation: `cancelled_count / total_count * 100`

رتبهم في صف واحد فوق.

#### الخطوة 2: إضافة Charts

اضغط **Add from library** ← اختار الـ visualizations اللي حفظتها:
- `Rides Status Distribution` (Pie)
- `Daily Revenue` (Line)
- `Rides by Status` (Bar)
- `Top 10 Drivers by Revenue` (Table)
- `Revenue vs Cancellations (Hourly)` (TSVB)

#### الخطوة 3: ترتيب الـ Dashboard

- اسحب وإفلت كل panel في مكانه
- resize الـ panels من الزاوية اليمنى السفلية
- الـ KPIs فوق (صف واحد)
- الـ Charts في المنتصف والأسفل

#### الخطوة 4: إضافة Global Filters

في أعلى الـ Dashboard:
1. اضغط **Add filter** (بجوار Search bar)
2. Field: `status` — Operator: `is` — Value: `completed`
3. هيفلتر كل الـ panels في نفس الوقت

**لإزالة الفلتر**: اضغط × بجانبه

#### الخطوة 5: Time Range

- الـ Time Range في أعلى يمين بيأثر على كل الـ panels
- ضبطه على `Last 30 days`
- اضغط **Auto refresh** وحط `1 minute` للـ real-time monitoring

#### الخطوة 6: Drilldown

اضغط على أي bar في الـ chart ← ستظهر خيارات:
- **Filter for**: فلتر على هذه القيمة
- **Filter out**: استثناء هذه القيمة
- **View documents**: شوف الـ documents المتعلقة

#### الخطوة 7: Markdown Panel

اضغط **Add panel** ← **Text** (Markdown) ← اكتب:
```markdown
## Rides Operations Dashboard
**Last Updated:** {{ now }}

### Color Guide
🟢 Green: Healthy  🟡 Yellow: Warning  🔴 Red: Critical

> Filter by time range or status using the controls above
```

#### حفظ الـ Dashboard

اضغط **Save** ← سمّيه `Rides Operations Dashboard` ← تقدر تحدد **Store time with dashboard** لو عايز التوقيت يتحفظ.

---

## 7. Logs

### إعداد Logs في Kibana

**المسار**: `Observability` ← `Logs`

أو من `Discover` باستخدام `app-logs` Data View.

### 7.1 استكشاف الـ Logs في Discover

1. اختار `app-logs` data view
2. Time range: `Last 30 days`
3. في الـ histogram هتشوف توزيع الـ log events على الوقت

### 7.2 فلترة الـ Logs بـ KQL

```kql
# كل الـ errors
level: error

# errors في الـ elasticsearch channel
level: error and channel: "elasticsearch"

# HTTP requests فوق 200ms
channel: "http" and duration_ms > 200

# payments معالجة
event: "payment.processed"

# رحلات ملغية مع السبب
event: "ride.cancelled"

# logs مرتبطة برحلة معينة
ride_id: "42"

# كل الأحداث المتعلقة برحلة معينة بالترتيب
ride_id: "100"

# HTTP 500 errors
channel: "http" and status_code: 500

# كل الـ errors والـ warnings
level: error or level: warning

# logs بطيئة (أكتر من 500ms)
duration_ms > 500
```

### 7.3 إضافة Columns في Log View

في Discover مع `app-logs`:
1. أضف columns: `level`, `event`, `message`, `ride_id`, `duration_ms`
2. Sort by `@timestamp` descending
3. هتشوف stream منظم للـ logs

### 7.4 Surrounding Documents (Context)

لما تلاقي error مثير للاهتمام:
1. اضغط على السهم بجانب الـ document
2. اضغط **View surrounding documents**
3. هتشوف الـ 5 logs قبله والـ 5 بعده
4. مفيد جداً لفهم سياق الـ error

### 7.5 Dashboard للـ Logs

اعمل Dashboard جديد `Logs Dashboard` وأضف:

#### Log Volume Over Time
- Lens ← Line Chart
- X-axis: `@timestamp` (Date histogram, interval: 1h)
- Y-axis: Count of records
- Break down: `level`

#### Error Rate
- Lens ← Metric
- Count, filter: `level: error`
- Color: Red

#### Log Level Distribution
- Lens ← Donut
- Slice by: `level`

#### Top Error Messages
- Lens ← Table
- Rows: `message.keyword` (top 10)
- Metric: Count
- Filter: `level: error`

#### HTTP Response Code Distribution
- Lens ← Bar
- X: `status_code`
- Y: Count
- Filter: `channel: http`

#### Slowest Endpoints
- Lens ← Bar Horizontal
- Y: `url`
- X: Average of `duration_ms`
- Sort descending

---

## 8. Alerts

### ما هي الـ Alerts؟

Kibana بيراقب البيانات تلقائياً وبيبعت notification لما تتحقق شرط معين.

### 8.1 إنشاء Alert على معدل الإلغاء

**المسار**: `Stack Management` ← `Rules` ← `Create rule`

```
Rule Type:   Elasticsearch Query
Name:        High Cancellation Rate Alert
```

**الإعدادات**:
```
Index:        rides
KQL Filter:   status: cancelled
Time field:   timestamp
Time window:  1 hour
Threshold:    IS ABOVE 50 (أكتر من 50 رحلة ملغية في ساعة = تنبيه)
Check every:  5 minutes
```

**Actions** (الإجراءات):
- اختار **Server log** (أو Email/Slack لو عندك connector)
- Message: `🚨 High cancellation rate! {{rule.name}} triggered at {{date}}`

### 8.2 Alert على الـ Errors في الـ Logs

```
Rule Type:    Elasticsearch Query
Name:         Critical Errors Alert
Index:        logs
KQL Filter:   level: error
Time window:  15 minutes
Threshold:    IS ABOVE 10
Check every:  1 minute
Message:      ⚠️ {{count}} errors detected in the last 15 minutes!
```

### 8.3 Alert على Response Time

```
Rule Type:    Elasticsearch Query
Name:         Slow API Alert
Index:        logs
KQL Filter:   channel: "http"
Aggregation:  AVERAGE of duration_ms
Time window:  5 minutes
Threshold:    IS ABOVE 300 (ms)
Check every:  2 minutes
Message:      🐢 API slow! Average response time: {{value}}ms
```

### 8.4 Anomaly Alert (مع ML)

بعد ما تعمل ML job (راجع القسم 10):
```
Rule Type:    Anomaly detection
Job:          rides_revenue_anomaly
Severity:     critical (score > 75)
Notify:       Every time an anomaly is found
```

### 8.5 إعداد Email Connector

**المسار**: `Stack Management` ← `Connectors` ← `Create connector`
```
Type:     Email
Name:     Gmail Alerts
Host:     smtp.gmail.com
Port:     587
From:     your-email@gmail.com
Username: your-email@gmail.com
Password: [App Password from Gmail]
```

---

## 9. Maps

### فتح Maps

**المسار**: `Maps` (أيقونة الخريطة في الشريط الجانبي)

### 9.1 إنشاء خريطة لمواقع Pickup

1. اضغط **Create map**
2. اضغط **Add layer** ← **Documents**
3. Data view: `rides`
4. Geospatial field: `pickup_location`
5. اضغط **Add layer**

الإعدادات:
- **Layer name**: Pickup Locations
- **Scaling**: Limit results to 10,000
- **Tooltip fields**: `ride_id`, `status`, `price`, `driver_id`

### 9.2 إضافة Heat Map Layer

1. **Add layer** ← **Heat map**
2. Data view: `rides`
3. Geospatial field: `pickup_location`
4. **Weight field**: `price` (يعني مناطق الرحلات الغالية هتكون أكثر حرارة)

### 9.3 Cluster Layer

1. **Add layer** ← **Clusters and grids**
2. Data view: `rides`
3. Geospatial field: `pickup_location`
4. **Show as**: Clusters
5. **Metric**: Count

بيجمع الـ points القريبة في clusters وبيعرض العدد.

### 9.4 Filter by Area (Spatial Filter)

في الخريطة:
1. اختار أداة **Draw shape** من أعلى
2. ارسم مربع أو دائرة حول منطقة (مثلاً وسط القاهرة)
3. هيفلتر تلقائياً على الرحلات جوا المنطقة دي
4. الفلتر بيأثر على كل الـ panels في الـ Dashboard لو كانت مرتبطة

### 9.5 Choropleth Map

لو عندك بيانات جغرافية (محافظات/مناطق):
1. **Add layer** ← **EMS Boundaries** (Elastic Maps Service)
2. اختار الـ boundary layer المناسب
3. ربطه بالبيانات عبر **Term Joins**

### 9.6 إضافة الخريطة للـ Dashboard

1. في الـ Dashboard اضغط **Add panel** ← **Maps**
2. اختار الخريطة اللي عملتها
3. الخريطة بتتفاعل مع باقي الـ panels (global filters بتأثر عليها)

---

## 10. Machine Learning

### ما هو ML في Elasticsearch؟

Elasticsearch Anomaly Detection بيحلل البيانات تلقائياً ويلاقي:
- **Anomalies**: قيم غير طبيعية (إيراد غريب، errors كتير فجأة)
- **Patterns**: أنماط متكررة (ساعات الذروة، يوم أعلى إيراداً)
- **Forecasting**: توقعات مستقبلية

### 10.1 إنشاء Anomaly Detection Job

**المسار**: `Machine Learning` ← `Anomaly Detection` ← `Create job`

**Job 1: اكتشاف شذوذ الإيراد اليومي**

```
Data view:   rides
Job type:    Single metric
Metric:      Sum of price (aggregation)
Split field:  -
Bucket span: 1h (فحص كل ساعة)
Filter:      status: completed
Job name:    rides_revenue_anomaly
```

بعد ما ينتهي الـ job:
- هيعرض timeline بـ anomaly score لكل نقطة
- **Severity**: Low (0-25), Minor (25-50), Major (50-75), Critical (75-100)
- اضغط على أي anomaly لتشوف التفاصيل

**Job 2: اكتشاف شذوذ معدل الإلغاء**

```
Metric:      Count
Filter:      status: cancelled
Split field: driver_id (لاكتشاف السائقين بمعدل إلغاء غير طبيعي)
Bucket span: 1h
Job name:    cancellation_rate_per_driver
```

### 10.2 Forecasting

بعد ما ينتهي الـ anomaly detection:
1. افتح الـ job
2. اضغط **Forecast**
3. حدد المدة: `7 days`
4. هيعرض توقع الإيراد للأيام الـ 7 الجاية مع confidence interval

### 10.3 شوف النتائج في Discover

ML بيضيف `.ml-anomalies-*` index بكل الـ anomalies:
1. اعمل Data View: `anomalies` على pattern `.ml-anomalies-*`
2. روح Discover واستكشف

---

## 11. Canvas

### ما هو Canvas؟

Canvas هو بيبني pixel-perfect presentations وreports باستخدام بيانات real-time.
مناسب للـ executive reports والـ presentations.

### 11.1 إنشاء Canvas Workpad

**المسار**: `Canvas` ← `Create workpad`

### 11.2 إضافة Metric بـ Elasticsearch Query

1. اضغط **Add element** ← **Metric**
2. في الـ Data panel (يمين):
   - Source: **Elasticsearch SQL**
   - Query:
   ```sql
   SELECT SUM(price) AS total_revenue
   FROM rides
   WHERE status = 'completed'
   ```
3. في الـ Display panel: غير الـ label لـ `Total Revenue (EGP)`

### 11.3 إضافة نص ديناميكي

```
Total Rides Today: {metric value}
As of {date}
```

### 11.4 Elasticsearch SQL في Canvas

```sql
-- إيراد الشهر الحالي
SELECT SUM(price) FROM rides
WHERE status = 'completed'
AND YEAR(timestamp) = 2026
AND MONTH(timestamp) = 3

-- أكتر 5 سائقين إيراداً
SELECT driver_id, COUNT(*) as trips, SUM(price) as revenue
FROM rides
WHERE status = 'completed'
GROUP BY driver_id
ORDER BY revenue DESC
LIMIT 5

-- نسبة الإلغاء
SELECT
  COUNT(CASE WHEN status = 'cancelled' THEN 1 END) * 100.0 / COUNT(*) AS cancellation_rate
FROM rides
```

---

## 12. Security

### ما هو RBAC في Kibana؟

Role-Based Access Control = كل مستخدم يشوف ويعمل بس اللي في صلاحيته.

### 12.1 إنشاء Role

**المسار**: `Stack Management` ← `Security` ← `Roles` ← `Create role`

**Role: Rides Analyst (Read-Only)**
```yaml
Name: rides_analyst
Indices:
  - names:      [rides, logs]
    privileges: [read, view_index_metadata]
Kibana:
  - spaces:    [default]
    features:
      discover:    [read]
      dashboard:   [read]
      visualize:   [read]
      maps:        [read]
      ml:          [read]
```

**Role: Rides Manager**
```yaml
Name: rides_manager
Indices:
  - names:      [rides]
    privileges: [read, write, create_index]
Kibana:
  - spaces:    [default]
    features:
      discover:    [all]
      dashboard:   [all]
      visualize:   [all]
      alerting:    [all]
```

### 12.2 إنشاء User

**المسار**: `Stack Management` ← `Security` ← `Users` ← `Create user`

```
Username:  analyst1
Full name: Ahmed Analyst
Email:     analyst@rides.com
Password:  SecurePass123!
Roles:     [rides_analyst]
```

### 12.3 Kibana Spaces

Spaces = بيئات منفصلة داخل Kibana. مفيد لـ:
- فصل environments: `staging` و `production`
- فصل teams: `operations` و `business`

**إنشاء Space**:
**المسار**: `Stack Management` ← `Kibana Spaces` ← `Create space`
```
Name:        Operations
URL:         /s/operations
Description: For operations team
Color:       #1F77B4
Features:    Discover, Dashboard, Visualize, Maps, Alerting
```

### 12.4 Field-Level Security

تقدر تمنع role من الوصول لـ fields معينة:
```yaml
Indices:
  - names:     [rides]
    privileges: [read]
    field_security:
      grant:   ['*']
      except:  ['user_id', 'driver_id']
```

---

## 13. ILM (Index Lifecycle Management)

### ما هو ILM؟

ILM = إدارة دورة حياة الـ index تلقائياً:
- **Hot**: البيانات الجديدة والـ active queries
- **Warm**: بيانات قديمة أقل query بس محتاجة للتحليل
- **Cold**: بيانات نادر الاستخدام (أبطأ، أرخص)
- **Delete**: حذف البيانات القديمة

### 13.1 إنشاء ILM Policy للـ Logs

**المسار**: `Stack Management` ← `Index Lifecycle Policies` ← `Create policy`

```yaml
Policy name: logs-lifecycle

Hot phase:
  Max age:  1 day
  Actions:
    Rollover:
      Max size:     50GB
      Max age:      1 day
    Set priority: 100

Warm phase (بعد 7 أيام):
  Move to warm: After 7 days
  Actions:
    Shrink:
      Number of shards: 1
    Force merge:
      Max segments:     1
    Set priority:       50

Cold phase (بعد 30 يوم):
  Move to cold: After 30 days
  Actions:
    Freeze index
    Set priority: 0

Delete phase (بعد 90 يوم):
  Delete index: After 90 days
```

### 13.2 ربط الـ Policy بالـ Index

```json
// في Dev Tools
PUT logs/_settings
{
  "lifecycle.name": "logs-lifecycle"
}
```

### 13.3 Index Template للـ Rollover

```json
PUT _index_template/logs-template
{
  "index_patterns": ["logs-*"],
  "template": {
    "settings": {
      "number_of_shards":   1,
      "number_of_replicas": 0,
      "lifecycle.name":     "logs-lifecycle",
      "lifecycle.rollover_alias": "logs"
    },
    "mappings": {
      "dynamic": false,
      "properties": {
        "@timestamp": { "type": "date" },
        "level":      { "type": "keyword" },
        "message":    { "type": "text" },
        "event":      { "type": "keyword" },
        "channel":    { "type": "keyword" }
      }
    }
  }
}

// إنشاء الـ initial index مع alias
PUT logs-000001
{
  "aliases": {
    "logs": {
      "is_write_index": true
    }
  }
}
```

---

## 14. نصائح الإنتاج

### 14.1 Mapping Best Practices

```json
// ✅ صح: dynamic: strict يمنع fields غير متوقعة
"dynamic": "strict"

// ✅ صح: keyword للـ exact match + text للـ full-text
"status": {
  "type":   "keyword",
  "fields": { "text": { "type": "text" } }
}

// ✅ صح: geo_point للمواقع
"pickup_location": { "type": "geo_point" }

// ❌ غلط: string بدل keyword/text (قديم)
"status": { "type": "string" }

// ✅ صح: تعطيل الـ _source لتوفير space (للـ metrics فقط)
"_source": { "enabled": false }
```

### 14.2 Performance Queries

```json
// ✅ استخدم filter بدل must للـ exact values
"bool": {
  "filter": [
    { "term":  { "status": "completed" } },
    { "range": { "price": { "gte": 100 } } }
  ]
}

// ✅ استخدم search_after بدل from/size للصفحات الكبيرة
"search_after": ["2026-03-01T00:00:00Z", "1000"]

// ✅ حدد الـ fields اللي محتاجها بس
"_source": ["ride_id", "status", "price"]

// ✅ استخدم bulk API بدل individual requests
POST _bulk
{ "index": { "_index": "rides", "_id": "1" } }
{ "ride_id": "1", "status": "completed" }

// ❌ غلط: from/size كبير جداً
"from": 10000, "size": 100
```

### 14.3 Production Checklist

```
Index Design:
  ✅ dynamic: strict في كل index
  ✅ number_of_shards مناسب لحجم البيانات (5-10GB لكل shard)
  ✅ number_of_replicas = 1 على الأقل في Production
  ✅ ILM policy معمولة ومربوطة
  ✅ refresh_interval = 30s للـ bulk indexing

Security:
  ✅ Authentication مفعّل
  ✅ TLS/SSL بين nodes وبين Kibana
  ✅ RBAC roles بمبدأ least privilege
  ✅ API Keys للتطبيقات (بدل username/password)

Monitoring:
  ✅ Stack Monitoring مفعّل
  ✅ Alert على cluster health
  ✅ Alert لما disk يتعدى 80%
  ✅ Alert على JVM heap > 85%

Backup:
  ✅ Snapshot repository معمول (S3 / GCS / Azure)
  ✅ Snapshot policy تلقائي يومي
  ✅ اختبار الـ restore دورياً

Kibana:
  ✅ Spaces منفصلة لكل team
  ✅ Dashboards متحفظة مع versions
  ✅ Index Patterns موثقة
```

### 14.4 أهم أوامر Docker للـ Maintenance

```bash
# شوف حالة الـ cluster
curl http://localhost:9200/_cluster/health?pretty

# شوف الـ indices وحجمها
curl http://localhost:9200/_cat/indices?v

# شوف الـ shards الـ unassigned
curl http://localhost:9200/_cat/shards?h=index,shard,prirep,state,unassigned.reason

# force merge لتحسين performance
curl -X POST http://localhost:9200/rides/_forcemerge?max_num_segments=1

# clear cache
curl -X POST http://localhost:9200/rides/_cache/clear
```

### 14.5 Kibana Shortcuts المفيدة

| Action | Shortcut |
|---|---|
| فتح Search Bar | `/` |
| تنفيذ query في Dev Tools | `Ctrl + Enter` |
| فتح Command Palette | `Ctrl + /` |
| الرجوع للخلف | `Alt + ←` |
| Refresh البيانات | `Ctrl + Shift + R` |
| تبديل Dark/Light mode | من `User Menu` ← `Theme` |

---

## الملخص العملي — كيف تبدأ؟

```bash
# 1. شغّل الـ Docker
docker compose up -d

# 2. شغّل الـ Setup
php artisan elastic:setup --rides=2000 --days=30

# 3. افتح Kibana
# http://localhost:5601

# 4. أنشئ Data Views
# Stack Management → Data Views
# rides  → timestamp field
# logs   → @timestamp field

# 5. ابدأ من Discover
# اختار rides → Last 30 days → استكشف

# 6. جرب Dev Tools
# GET rides/_search
# GET rides/_search { "aggs": { "by_status": { "terms": { "field": "status" } } } }

# 7. ابني Dashboard
# Visualize → Create → Lens (الأسهل)
# اعمل 5-6 charts وضيفهم في Dashboard
```

---

## روابط مرجعية مهمة

- [Kibana Guide (Official)](https://www.elastic.co/guide/en/kibana/current/)
- [Elasticsearch Query DSL](https://www.elastic.co/guide/en/elasticsearch/reference/current/query-dsl.html)
- [KQL Reference](https://www.elastic.co/guide/en/kibana/current/kuery-query.html)
- [Elasticsearch Aggregations](https://www.elastic.co/guide/en/elasticsearch/reference/current/search-aggregations.html)
- [Lens Documentation](https://www.elastic.co/guide/en/kibana/current/lens.html)
- [Machine Learning Docs](https://www.elastic.co/guide/en/machine-learning/current/)
- [ILM Reference](https://www.elastic.co/guide/en/elasticsearch/reference/current/index-lifecycle-management.html)
- [Elastic Common Schema (ECS)](https://www.elastic.co/guide/en/ecs/current/)
