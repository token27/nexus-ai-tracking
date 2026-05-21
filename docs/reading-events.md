# Querying and Aggregation

`nexus-ai-tracking` provides two complementary approaches to reading data:

1. **Direct one-liners** — when you need a single result without filters
2. **`QueryBuilder`** — fluent, accumulated filter criteria with terminal resolution

---

## Direct One-liners (no filters)

`TrackingEngine::using()` returns a `TrackingBuilder` directly, so all read methods chain immediately:

```php
use Token27\NexusAI\Tracking\Engine\TrackingEngine;

// Find all events for a run — in one expression:
$events = TrackingEngine::using('sqlite', '/data/db.sqlite')
    ->query()
    ->findByRun('run-uuid-001');

// List the last 10 runs:
$runs = TrackingEngine::using('sqlite', '/data/db.sqlite')
    ->query()
    ->runs(limit: 10, offset: 0);
```

---

## QueryBuilder — Fluent Queries

Use `->query()` to open a fluent query. Accumulate zero or more filter criteria with `with*()` setters, then call a terminal method to execute.

```php
$tracker = TrackingEngine::using('sqlite', '/data/db.sqlite');
```

### `->metrics()` — Metrics

```php
$metrics = $tracker->query()
    ->withData('model', 'gpt-4o')
    ->withData('content_type', 'article')
    ->withLastPeriod('-7 days')        // shorthand for withDateFrom
    ->metrics();

echo $metrics->totalExecutions;        // int
echo $metrics->totalTokens;            // int
echo $metrics->totalCostUsd;           // float
echo $metrics->avgLatencyMs;           // float
```

### `->count()` — Quick execution count

```php
$count = $tracker->query()
    ->withData('model', 'claude-3.5-sonnet')
    ->withLastPeriod('-30 days')
    ->count();
```

### `->search()` — Paginated event search

```php
$events = $tracker->query()
    ->withData('error', 'timeout')
    ->withLastPeriod('-1 month')
    ->search(limit: 5);
```

### `->runs()` — Paginated run list

```php
$runs = $tracker->query()
    ->withData('content_type', 'seo-blog')
    ->withDateFrom(new DateTimeImmutable('-30 days'))
    ->runs(limit: 20, offset: 0);

foreach ($runs as $run) {
    echo "{$run->runId} | {$run->status->name}\n";
    echo "Run cost so far: \${$run->totalCostUsd}\n";
}
```

### `->findByRun()` — Event chain for a specific run

```php
// Note: findByRun() ignores accumulated filter criteria — it's a direct lookup.
$events = $tracker->query()->findByRun('run-uuid-001');

foreach ($events as $event) {
    echo "[{$event->eventType->value}] {$event->id}\n";
}
```

---

## All Filter Methods

| Method | Filters on |
|---|---|
| `->withData(string $key, mixed $value)` | `data[$key]` (or deep dot-notation) |
| `->withDateFrom(DateTimeImmutable)` | timestamp ≥ date |
| `->withDateTo(DateTimeImmutable)` | timestamp ≤ date |
| `->withLastPeriod(string)` | dateFrom = `new DateTimeImmutable($modifier)` (e.g. `'-7 days'`) |
| `->withEventType(ExecutionEventType)` | event type |
| `->withFilter(EventFilter)` | Applies a pre-packaged immutable `EventFilter` |

---

## Aggregation Accuracy

Aggregation functions read `cost_usd`, `tokens`, and `latency_ms` via deep array extraction from each event's `$data` payload. For accurate results, these keys must be present — which is guaranteed when you use `EventData::create()` or `EventBuilder::withCostUsd()` / `withTokens()` / `withLatencyMs()`.

> **Tip**: The `sqlite` backend fully supports all filter and aggregation combinations in a single SQL query (using natively compiled `json_extract`). The `jsonfile` backend executes in-memory array filtering — fine for low-volume use but not recommended for large-scale dashboards.

---
[❮ Previous: Recording Events](recording-events.md) | [Next: Backends (Stores) ❯](backends.md)
