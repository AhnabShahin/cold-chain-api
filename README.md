# Cold-Chain Alert Engine

A multi-tenant backend for cold-chain temperature monitoring. Tenants register
sensors, sensors push readings, and when a reading breaks a tenant-defined rule
the system delivers a **signed, queued, retried** webhook to the tenant's own
URL. Built with **Laravel 11 + Sanctum**.

> Reliability goals: **no lost alerts, no duplicate alerts, strict tenant
> isolation at every layer — including background jobs.**

---

## Table of contents

1. [Tech stack & key decisions](#tech-stack--key-decisions)
2. [Setup](#setup)
3. [Architecture overview](#architecture-overview)
4. [Multi-tenancy strategy](#multi-tenancy-strategy)
5. [Alert states](#alert-states-how-they-work)
6. [Webhooks: signing & retries](#webhooks-signing--retries)
7. [Reading ingestion](#reading-ingestion)
8. [Security](#security)
9. [Performance](#performance)
10. [API reference](#api-reference)
11. [Testing](#testing)
12. [Tools (simulator & mock receiver)](#tools)
13. [Trade-offs](#design-decisions--trade-offs)
14. [Submission](#submission)

---

## Tech stack & key decisions

| Concern | Choice | Why |
|---|---|---|
| Framework | Laravel 11 (PHP 8.3) | Mature queue, policies, Sanctum, Eloquent global scopes |
| Auth | Sanctum personal access tokens | Simple stateless bearer tokens for an API-first dashboard |
| Queue | Laravel Queues (`redis` driver, `database` fallback) | Reading processing & webhook delivery run off-request |
| DB | MySQL 8 (dev & prod); SQLite only for the in-memory test suite | Same engine locally and in production — no surprises |
| Redis client | `predis/predis` (pure PHP) | No PHP extension to compile on Windows/WAMP |
| Webhook signing | HMAC-SHA256 | Standard, lets receivers verify authenticity |

The queue driver is set by `QUEUE_CONNECTION`. Point it at **Redis**
(`QUEUE_CONNECTION=redis`) when a Redis server is available; it falls back to the
**`database`** driver (a MySQL `jobs` table) with no code changes — both satisfy
the "Laravel Queues" requirement for reliable, off-request processing.

---

## Setup

### Requirements
- PHP 8.3+, Composer 2
- MySQL 8 (e.g. via WAMP/XAMPP/standalone)
- Redis (optional — enables the `redis` queue driver; without it the app uses the
  `database` queue driver on MySQL)

### Quick start (MySQL)

```bash
composer install
cp .env.example .env          # already present after a fresh clone
php artisan key:generate
```

Create the database and point `.env` at it:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=cold-chain
DB_USERNAME=root
DB_PASSWORD=
```

```sql
CREATE DATABASE `cold-chain` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

```bash
php artisan migrate:fresh --seed   # schema + 2 demo tenants; prints keys
```

> MySQL note: `AppServiceProvider` calls `Schema::defaultStringLength(191)` so
> that composite unique keys (e.g. `users` on `tenant_id`+`email`) stay within
> MySQL's index byte limit under `utf8mb4`.

The seeder prints login credentials and **sensor API keys** for two demo
tenants (Acme Pharmacy, Globex Cold Storage). Save them.

### Run the stack (three processes)

```bash
# 1) API
php artisan serve                     # http://127.0.0.1:8000

# 2) Queue worker (processes readings AND webhook deliveries)
php artisan queue:work --queue=webhooks,default

# 3) Scheduler (offline detection runs every minute)
php artisan schedule:work
```

> In production run the webhook queue on its **own** worker pool
> (`queue:work --queue=webhooks`) and scale it independently so one slow
> endpoint never slows ingestion.

### Using Redis for the queue

The `predis/predis` client ships with the project, so no PHP extension is
needed. With a Redis server running, set in `.env`:

```env
QUEUE_CONNECTION=redis
REDIS_CLIENT=predis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
```

On Windows, a drop-in Redis server is [Memurai](https://www.memurai.com/) or a
Redis instance under WSL2. Without a Redis server the default `database` queue
driver (a MySQL `jobs` table) is used — same job code, same guarantees.

### Docker (optional)

```bash
docker compose up -d        # app + MySQL + Redis + queue worker + scheduler
docker compose exec app php artisan migrate --seed
```

---

## Architecture overview

```
                 ┌─────────────────────── Dashboard API (Sanctum + X-Tenant-ID) ──────────────────────┐
  Owner/Staff ──▶│  sensors · alert-rules · webhook-endpoints · users · reports · resend delivery      │
                 └───────────────────────────────────────────────────────────────────────────────────┘

  Sensor ──X-Sensor-Key──▶ POST /api/readings ──validate──▶ 202 Accepted
                                     │
                                     ▼ (queue: default)
                         ┌───────────────────────┐
                         │   ProcessReadingJob    │  store reading (dedup) → update sensor
                         │                        │  → AlertEvaluator (state machine)
                         └───────────┬────────────┘
                                     │ on state change
                                     ▼
                         ┌───────────────────────┐        ┌──────────────────────┐
                         │     WebhookService     │ emits  │  SendWebhookJob      │
                         │  event → N deliveries  │──────▶ │  (queue: webhooks)   │─HMAC─▶ tenant URL
                         └───────────────────────┘        │  sign · timeout · retry
                                                           └──────────────────────┘
  Scheduler (every minute) ─▶ DetectOfflineSensorsJob ─▶ sensor.offline event (once per outage)
```

Layering:
- **Controllers** are thin: validate (Form Requests), authorize (Policies),
  delegate.
- **Services** (`AlertEvaluator`, `WebhookService`) hold business logic.
- **Jobs** do all heavy / outbound work on the queue.
- **Support** (`TenantContext`, `UrlSafety`) are cross-cutting helpers.

---

## Multi-tenancy strategy

Isolation is enforced in **four** places, all anchored on a single
`TenantContext` object (one per request / job).

1. **Database queries** — every tenant-owned model uses the `BelongsToTenant`
   trait, which adds a global `TenantScope`. Once a tenant is in context, *every*
   query is automatically filtered by `tenant_id`, and `tenant_id` is
   auto-filled on insert. There is no way to "forget" the `where`.

2. **Route-model binding** — because the scope is global, an id belonging to
   another tenant resolves to **no row → 404** (never 403), so a tenant cannot
   even infer that another tenant's record exists. `ResolveTenant` is forced
   ahead of `SubstituteBindings` in the middleware priority list so bindings are
   always tenant-scoped.

3. **Authorization** — Policies check the user's **role**; cross-tenant access
   is already impossible by the time a policy runs.

4. **Background work** — this is where most implementations leak. Every job
   (`ProcessReadingJob`, `SendWebhookJob`, `DetectOfflineSensorsJob`) carries an
   explicit `tenantId` and re-establishes `TenantContext` at the top of
   `handle()`. The cross-tenant `DetectOfflineSensorsJob` reads sensors globally
   but switches context per sensor (`TenantContext::run()`) before any write or
   webhook fan-out.

**Two tenant entry points:**
- Dashboard: `X-Tenant-ID` header, verified against the authenticated user's
  tenant (mismatch → 404).
- Ingestion: sensors are not users — they send the tenant's **sensor API key**
  (`X-Sensor-Key`), looked up by SHA-256 hash; the raw key is never stored.

---

## Alert states (how they work)

A rule is `value > threshold` or `value < threshold`, held for `duration_minutes`
(`0` = immediate). State lives on the rule (`OK` / `ALERTING`); alert **history**
rows capture each episode.

```
         condition holds for the full duration
  OK ───────────────────────────────────────────▶ ALERTING   (emit alert.triggered)
   ▲                                                   │
   │          a reading no longer breaks the rule      │
   └───────────────────────────────────────────────────┘      (emit alert.resolved, episode RESOLVED)
```

Implemented in `AlertEvaluator` with these guarantees:

- **Duration window** — tracked via `breach_started_at`. A rule only fires once
  `reading_timestamp − breach_started_at ≥ duration`. We never load all readings
  into memory.
- **State-change only** — webhooks are emitted *only* on a transition. More bad
  readings while already `ALERTING` emit nothing.
- **Duplicates** — the `unique(sensor_id, recorded_at)` index makes a repeated
  reading a no-op; the job checks `wasRecentlyCreated` and skips re-evaluation.
- **Out-of-order** — all comparisons use the **reading's own timestamp**, not
  arrival time. A late/older reading can refine the breach window but cannot
  drive a forward transition (guarded by `last_evaluated_at`).
- **Concurrency** — each rule row is `lockForUpdate` inside a transaction, so two
  workers processing the same sensor cannot double-fire. Webhooks are emitted
  only *after* the state transaction commits.

Alert history stores `started_at`, `ended_at`, and `triggered_value`.

---

## Webhooks: signing & retries

Events: `alert.triggered`, `alert.resolved`, `sensor.offline`.

A single **event** fans out to one **delivery** per active, subscribed endpoint.
Each delivery is a `SendWebhookJob` on the dedicated `webhooks` queue.

**Signing** — the exact JSON body is signed with HMAC-SHA256 using the
endpoint's secret. Headers sent:
- `X-Signature: sha256=<hex>`
- `X-Event-Id: evt_...`
- `X-Timestamp: <unix>`

**Delivery guarantees:**
- Sent from the queue, **never** inside the API request.
- 5-second timeout per attempt.
- Retries on non-2xx/timeout with **exponential backoff** `[60, 300, 900, 1800,
  3600]s` — at least 5 retries (`max_attempts = 6`).
- The **same event id** is reused on every retry → receivers can de-duplicate.
- Every attempt is logged (`webhook_delivery_attempts`): attempt number, status,
  response code, error, duration. The `webhook_deliveries` row tracks current
  status, attempt count, and `next_retry_at`.
- One slow/failing endpoint occupies a single webhook worker and never blocks
  ingestion or other tenants.
- Owners can **re-send** a delivery (`POST /webhook-deliveries/{id}/resend`),
  which re-queues the *same* event id.

**SSRF protection** — webhook URLs that resolve to localhost / private / reserved
IP ranges are rejected at creation **and** re-checked at send time. Private URLs
are allowed only via `WEBHOOK_ALLOW_PRIVATE_URLS=true` (local dev, e.g. to reach
the included mock receiver).

### Verifying a signature (receiver side)

```php
$expected = 'sha256=' . hash_hmac('sha256', $rawBody, $endpointSecret);
if (! hash_equals($expected, $request->header('X-Signature'))) abort(401);
```

---

## Reading ingestion

`POST /api/readings` with `X-Sensor-Key`:

```json
{ "sensor_id": "fridge-01", "value": 9.2, "timestamp": "2026-11-26T19:05:00Z" }
```

- Validated by a Form Request (numeric value, ISO timestamp, **reject > 5 min in
  the future**).
- `sensor_id` must belong to the key's tenant, else 404.
- Returns **202 Accepted** immediately; `ProcessReadingJob` does storage, dedup,
  sensor-state update, and alert evaluation on the queue.
- Rate limited per sensor key (`throttle:readings`, default 600/min).

---

## Security

- **Sensor API keys** stored as SHA-256 hashes only.
- **Webhook secrets** encrypted at rest (`encrypted` cast) and never returned
  after creation (shown once as `secret_once`), never logged.
- **Mass assignment** controlled via explicit `$fillable`.
- **Authorization** entirely in Policies — none in controllers.
- **Rate limiting** on login, dashboard, and (aggressively) ingestion.
- **Safe errors** — a consistent JSON envelope; internals hidden unless
  `APP_DEBUG`.
- **SSRF** guard on all outbound webhook URLs.

---

## Performance

- **Ingestion stays fast**: validate → enqueue → 202. No DB writes beyond the
  dispatch happen in the request.
- **Indexes** on the hot paths:
  - `readings(sensor_id, recorded_at)` and `readings(tenant_id, recorded_at)`
  - `alerts(tenant_id, state)`, `alerts(alert_rule_id, ended_at)`
  - `alert_rules(tenant_id, current_state)`, `webhook_deliveries(tenant_id, status)`
- **No full-table scans to evaluate rules**: the state machine keeps
  `breach_started_at` / `last_evaluated_at` on the rule, so a reading is O(active
  rules on that sensor), not O(all readings).
- **No N+1**: reporting endpoints eager-load relations (`with(...)`), including
  `latestOfMany` for sensor status.
- **Pagination** on every list endpoint.

---

## API reference

Base URL: `/api`. All dashboard routes require
`Authorization: Bearer <token>` **and** `X-Tenant-ID: <id>`.

### Auth
| Method | Path | Notes |
|---|---|---|
| POST | `/login` | body: `tenant_id`, `email`, `password` → token |
| GET | `/me` | current user |
| POST | `/logout` | revoke current token |

### Ingestion
| Method | Path | Auth |
|---|---|---|
| POST | `/readings` | `X-Sensor-Key` |

### Managed resources (write = Owner only)
| Resource | Routes |
|---|---|
| Sensors | `GET/POST /sensors`, `GET/PUT/DELETE /sensors/{id}` |
| Alert rules | `GET/POST /alert-rules`, `GET/PUT/DELETE /alert-rules/{id}` |
| Webhook endpoints | `GET/POST /webhook-endpoints`, `GET/PUT/DELETE /webhook-endpoints/{id}` |
| Users | `GET/POST /users`, `GET/PUT/DELETE /users/{id}` (Owner only) |

### Reporting (both roles)
| Method | Path | Filters |
|---|---|---|
| GET | `/reports/alerts` | `from`, `to`, `sensor_id`, `state` |
| GET | `/reports/sensor-status` | — |
| GET | `/reports/webhook-deliveries` | `webhook_endpoint_id`, `status` |
| GET | `/webhook-deliveries/{id}` | detail + attempt log |
| POST | `/webhook-deliveries/{id}/resend` | Owner only |

A ready-to-import **Postman collection** is in
[`docs/postman_collection.json`](docs/postman_collection.json).

---

## Testing

```bash
php artisan test
```

Feature tests cover the evaluation criteria:
- **Tenant isolation** — cross-tenant access returns 404; listings are scoped;
  ingestion rejects foreign sensors.
- **Alert logic** — duration gating, immediate (duration 0), resolve,
  no-duplicate-while-alerting, out-of-order handling.
- **Webhook reliability** — HMAC signing, only-subscribed endpoints, failure
  logging + retry/backoff policy, cross-tenant fan-out isolation.
- **Auth / RBAC** — login, Owner-can / Staff-cannot, unauthenticated rejected.

---

## Tools

**Sensor simulator** (`php artisan simulate:readings`) — pretends to be a sensor
and POSTs readings to the API over HTTP, so it exercises the whole pipeline
(sensor-key auth → validation → queue → alert state machine → webhooks). Pick a
scenario:

| Scenario  | What it demonstrates |
|-----------|----------------------|
| `full`    | normal → breach (**ALERTING** + webhook) → normal (**RESOLVED** + webhook) — ideal for a demo video |
| `normal`  | a handful of safe readings; nothing alerts |
| `breach`  | a back-dated breach that satisfies the duration window and fires immediately |
| `resolve` | a single safe reading that clears an active alert |
| `edge`    | duplicate (ignored), out-of-order (handled by timestamp), future timestamp (**422** rejected) |

```bash
# the sensor key is printed by `php artisan migrate:fresh --seed`
php artisan simulate:readings --key=sk_xxx --scenario=full
```

Useful options: `--sensor=fridge-01`, `--url=http://127.0.0.1:8000`,
`--interval=2` (real seconds between sends, for pacing a demo),
`--normal=4.0 --breach=9.5`. Run a worker alongside it so the readings are
actually processed: `php artisan queue:work --queue=webhooks,default`.

**Mock webhook receiver** — verifies the signature and logs each delivery:

```bash
WEBHOOK_SECRET=<endpoint_secret> php -S 127.0.0.1:9000 tools/mock-webhook-receiver.php
# set FAIL_RATE=0.5 to exercise retries
```

Point a webhook endpoint at `http://127.0.0.1:9000` with
`WEBHOOK_ALLOW_PRIVATE_URLS=true`.

---

## Design decisions & trade-offs

- **Redis queue, with a MySQL `database` fallback.** Set `QUEUE_CONNECTION=redis`
  where a Redis server is available; otherwise the `database` driver runs the
  identical job code on a MySQL `jobs` table. Delivery concurrency = number of
  worker processes and the 5s timeout caps head-of-line blocking either way;
  Redis + multiple `--queue=webhooks` workers gives the best parallel isolation.
  Switching drivers is one config change, no code change.
- **State on the rule, history in `alerts`.** Simple, cheap to query, and avoids
  scanning readings. The trade-off is that fully reprocessing deep historical
  out-of-order backfills would need a replay job; the common streaming/slightly-
  late case is handled correctly via timestamps.
- **404 over 403 for cross-tenant.** Prevents resource-existence inference, at
  the cost of slightly less "helpful" errors — the right call for isolation.
- **Email unique per tenant.** The same person can belong to multiple tenants,
  so `login` takes `tenant_id` + `email` + `password`.
- **Framework-native retries/backoff** (`tries()` + `backoff()`) rather than a
  hand-rolled scheduler — fewer moving parts, and `next_retry_at` is still
  recorded for visibility.

---

## Submission

**Deliverables (per the assessment brief):**

| # | Required | Where it is |
|---|----------|-------------|
| 1 | **GitHub repository link** | `<add your repository URL here>` |
| 2 | **README** — Setup instructions | [Setup](#setup) |
| 3 | **README** — Architecture overview | [Architecture overview](#architecture-overview) |
| 4 | **README** — Multi-tenancy strategy | [Multi-tenancy strategy](#multi-tenancy-strategy) |
| 5 | **README** — How alert states & webhook retries work | [Alert states](#alert-states-how-they-work) · [Webhooks: signing & retries](#webhooks-signing--retries) |
| 6 | **README** — Key design decisions & trade-offs | [Design decisions & trade-offs](#design-decisions--trade-offs) |
| 7 | **Postman collection / API usage examples** | [`docs/postman_collection.json`](docs/postman_collection.json) · [API reference](#api-reference) |
| 8 | **Demo video (5–10 min)** | `<add your Google Drive / unlisted YouTube link here>` |

**How to submit**

1. Push this repository to GitHub and copy the repo link into row 1 above.
2. Record the demo video (architecture, tenant isolation, auth/RBAC, full
   reading → alert → webhook flow incl. a retry, and reporting), upload it to
   Google Drive or unlisted YouTube, and copy the link into row 8.
3. Email **both links** (repository + video) to **hr@inforisen.com**.

> **Deadline:** December 2, 2026, 9:00 AM.

---

🤖 Generated with [Claude Code](https://claude.com/claude-code)
