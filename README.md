# Laravel Elasticsearch — Rides System

> نظام رحلات (Uber-like) يطبّق أفضل ممارسات **Elasticsearch** و**Kibana** باستخدام Laravel 13.

---

## Stack

|                             | الإصدار |
| --------------------------- | ------- |
| PHP                         | 8.3     |
| Laravel                     | 13      |
| elasticsearch/elasticsearch | ^8.17   |
| Elasticsearch               | 8.13.4  |
| Kibana                      | 8.13.4  |

---

## البداية السريعة

### 1. تشغيل Elasticsearch + Kibana

```bash
cd elastic-infra
docker compose up -d
```

### 2. تثبيت المشروع

```bash
composer install
cp .env.example .env
php artisan key:generate
```

### 3. إعداد البيانات (migrations + seed + ES indices)

```bash
php artisan elastic:setup --rides=2000 --days=30
```

### 4. تشغيل السيرفر

```bash
composer run dev
```

---

## Artisan Commands

| الأمر                                    | الوصف                                         |
| ---------------------------------------- | --------------------------------------------- |
| `php artisan elastic:setup`              | إعداد كامل (DB + ES indices + بيانات تجريبية) |
| `php artisan elastic:reindex`            | مزامنة الرحلات من DB لـ Elasticsearch         |
| `php artisan elastic:create-index rides` | إنشاء index محدد                              |

---

## API Endpoints

```
GET  /api/search/rides          بحث في الرحلات (status, price, driver_id...)
GET  /api/search/rides/nearby   بحث جغرافي (lat, lon, distance)
GET  /api/search/rides/stats    إحصائيات واجميع (aggregations)
GET  /api/search/rides/scroll   pagination بـ search_after
GET  /api/search/rides/health   صحة الـ cluster والـ index
```

---

## الأدلة التفصيلية

- **`GUIDE.md`** — شرح كامل للكود والمفاهيم (Mapping, Events, Bulk Indexing...)
- **`KIBANA_BEST_PRACTICES.md`** — دليل Kibana من الصفر (KQL, Dashboards, ML, Alerts...)

---

## Docker Infrastructure

ملف Docker منفصل في `elastic-infra/` — يمكن نقله لأي مكان.

```bash
cd elastic-infra
docker compose up -d                         # ES + Kibana
docker compose --profile logstash up -d      # + Logstash
```
