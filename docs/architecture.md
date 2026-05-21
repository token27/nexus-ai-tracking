# Architecture

`nexus-ai-tracking` follows the unified **Engine → Builder → Store** pattern used across the Nexus AI ecosystem.

> See [Diagrams](diagrams.md) for Mermaid visualizations of every layer.

---

## Layers

### 1. Entry Layer — `TrackingEngine`

The only entry point. Provides zero-config static factories so consumers never instantiate internal classes directly.

```
TrackingEngine::using('sqlite', $path)   → resolves driver via registry
TrackingEngine::null()                   → NullExecutionStore (no-op)
TrackingEngine::withStore($store)        → direct injection
TrackingEngine::withProvider($provider)  → custom driver registration
```

Returns a **`TrackingBuilder`** in all cases.

---

### 2. Builder Layer

Three complementary builders, each with a single responsibility:

| Builder | Entry | Purpose |
|---|---|---|
| `TrackingBuilder` | `TrackingEngine::using()` | Session handle — opens EventBuilder or QueryBuilder |
| `EventBuilder` | `$tracker->track(type, runId)` | Fluent event construction + `->record()` |
| `QueryBuilder` | `$tracker->query()` | Fluent filter accumulation + terminal resolution |

**`EventBuilder`**: All `with*()` setters accumulate payload. `->record()` persists the event and **returns the parent `TrackingBuilder`** enabling multi-event chaining.

**`QueryBuilder`**: All `with*()` setters accumulate filter criteria inside an immutable `EventFilter`. Terminal methods (`metrics()`, `runs()`, `search()`, `count()`, etc.) execute against the store.

---

### 3. Payload Layer — `EventData`

A dedicated fluent builder for the `$data` dictionary inside `ExecutionEvent`. Decouples payload assembly from event dispatch — useful for reusable, testable payloads.

```php
$data = EventData::create()
    ->withModel('gpt-4o')->withCostUsd(0.05)->withTokens(1250)->withLatencyMs(1500)
    ->with('custom_metadata', ['prompt_version' => 'v2.1']);

$tracker->track(ExecutionEventType::STEP_COMPLETED, $runId)
    ->withEventData($data)
    ->record();
```

---

### 4. Registry Layer — `TrackingRegistry`

Resolves driver names to `ExecutionStoreInterface` implementations. Resolution order:

1. **Resolved cache** — previously created store for this driver+path
2. **Registered factories** — closures registered via `->register()`
3. **Dynamic providers** — `StoreProviderInterface` chain (checked at resolve time)
4. `InvalidDriverException`

`DefaultStoreCatalog` pre-populates the registry with `jsonfile`, `sqlite`, `memory`, and `null`.

---

### 5. Storage Layer — `ExecutionStoreInterface`

Four built-in implementations:

| Store | Best for |
|---|---|
| `JsonFileExecutionStore` | Log files, batch analytics, no DB required |
| `SqliteExecutionStore` | Full aggregation, local/embedded DB |
| `InMemoryExecutionStore` | Tests, ephemeral scripts |
| `NullExecutionStore` | Optional tracking, no-op placeholder |

**Extend**: Implement `ExecutionStoreInterface` + optionally `StoreProviderInterface` to plug in any backend (MySQL, Redis, BigQuery, etc.) without touching the library source.

---

### 6. Core Models (Value Objects)

All immutable, serializable, and reconstructible from arrays. The dynamic data payloads are accessed via fluent wrapper classes:

| Model | Role |
|---|---|
| `ExecutionEvent` | Append-only event record |
| `EventData` | Mutable builder → immutable `toArray()` |
| `DynamicBag` | Fluent OO wrapper around nested associative arrays (`$event->asBag()`) |
| `EventFilter` | Immutable query criteria VO |
| `QueryMetrics` | Immutable metrics result |
| `RunSummary` | Materialized run projection |

---

[❮ Previous: Installation](installation.md) | [Next: Diagrams ❯](diagrams.md)
