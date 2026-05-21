# Full API Reference

Complete reference for every public method in `nexus-ai-tracking`.

---

## TrackingEngine (Entry Point)

Static facade. All initialization methods return a `TrackingBuilder`.

| Method | Returns | Description |
|---|---|---|
| `::using(string $driver, ?string $path = null)` | `TrackingBuilder` | Resolve a driver by name via the default registry |
| `::null()` | `TrackingBuilder` | No-op tracker. All operations are silently discarded |
| `::withStore(ExecutionStoreInterface $store)` | `TrackingBuilder` | Inject a pre-built store directly |
| `::withProvider(StoreProviderInterface $provider)` | `TrackingEngine` | Register a custom provider. Chain `->make()` to get the builder |
| `->make(string $driver, ?string $path = null)` | `TrackingBuilder` | Resolve a driver from this engine's registry |

### Built-in Drivers

| Alias | Store | Notes |
|---|---|---|
| `jsonfile`, `json` | `JsonFileExecutionStore` | JSONL files per month partition |
| `sqlite` | `SqliteExecutionStore` | Requires `pdo_sqlite` |
| `memory`, `inmemory` | `InMemoryExecutionStore` | RAM-only, ideal for tests |
| `null` | `NullExecutionStore` | No-op, never throws |

---

## TrackingBuilder

Returned by `TrackingEngine`. All fluent; `->getStore()` and `->getDriverClass()` are accessors.

### Event Recording

| Method | Returns | Description |
|---|---|---|
| `->track(ExecutionEventType $type, string $runId)` | `EventBuilder` | Start building a new event for this run |
| `->record(ExecutionEvent $event)` | `void` | Record a pre-built event directly |

### Querying

| Method | Returns | Description |
|---|---|---|
| `->query()` | `QueryBuilder` | Start a fluent query with filter accumulation |

### Accessors

| Method | Returns | Description |
|---|---|---|
| `->getStore()` | `ExecutionStoreInterface` | Underlying store (for DI injection) |
| `->getDriverClass()` | `string` | FQCN of the active store |

---

## EventBuilder

Returned by `TrackingBuilder::track()`. All `with*()` setters return `static`.

### Envelope Setters

| Method | Description |
|---|---|
| `->withId(string $id)` | Override auto-generated event ID |
| `->withParentId(string $parentId)` | Set parent event for nested spans |
| `->withTimestamp(DateTimeImmutable $ts)` | Override auto-generated timestamp |

### Payload Shorthands

| Method | Key in `$data` |
|---|---|
| `->withType(string)` | `type` |
| `->withModel(string)` | `model` |
| `->withProvider(string)` | `provider` |
| `->withCostUsd(float)` | `cost_usd` |
| `->withTokens(int)` | `tokens` |
| `->withLatencyMs(float)` | `latency_ms` |
| `->withTotalCostUsd(float)` | `total_cost_usd` |
| `->withTotalTokens(int)` | `total_tokens` |
| `->withTotalLatencyMs(float)` | `total_latency_ms` |
| `->withEventData(EventData $data)` | merges VO payload |
| `->with(string $key, mixed $value)` | any key (escape hatch / dynamic properties) |

### Terminal Methods

| Method | Returns | Description |
|---|---|---|
| `->record()` | `TrackingBuilder` | Persist event, return parent for chaining |
| `->build()` | `ExecutionEvent` | Build without persisting (useful for tests) |

---

## QueryBuilder

Returned by `TrackingBuilder::query()`. All `with*()` setters return `static` and accumulate conditions into an `EventFilter`.

### Filter Setters

| Method | Filters on |
|---|---|
| `->withData(string $dotPath, mixed $value)` | `data[$dotPath]` |
| `->withDateFrom(DateTimeImmutable)` | timestamp ≥ |
| `->withDateTo(DateTimeImmutable)` | timestamp ≤ |
| `->withLastPeriod(string $modifier)` | dateFrom = `new DateTimeImmutable($modifier)` |
| `->withEventType(ExecutionEventType)` | event_type |
| `->withFilter(EventFilter $filter)` | appends a pre-built filter |
| `->withFilters(EventFilter[] $filters)` | appends multiple pre-built filters |

### Terminal Methods

| Method | Returns | Description |
|---|---|---|
| `->metrics()` | `QueryMetrics` | Totals across all matching events |
| `->search(int $limit, int $offset)` | `ExecutionEvent[]` | Paginated list of events matching filters |
| `->first()` | `?ExecutionEvent` | First matching event |
| `->runs(int $limit, int $offset)` | `RunSummary[]` | Paginated list of runs |
| `->findByRun(string $runId)` | `ExecutionEvent[]` | Direct run lookup (ignores filter criteria) |
| `->count()` | `int` | Equivalent to `metrics()->totalExecutions` |

---

## EventData

Fluent payload builder. All `with*()` setters return `static` and match `EventBuilder` methods.

### Factories

| Method | Description |
|---|---|
| `::create()` | Empty payload builder |

### Accessors

| Method | Returns |
|---|---|
| `->toArray()` | `array<string,mixed>` |
| `->has(string $key)` | `bool` |
| `->get(string $key, mixed $default)` | `mixed` |
| `->merge(EventData $other)` | `static` |

---

## QueryMetrics (Value Object)

| Property | Type | Description |
|---|---|---|
| `$totalExecutions` | `int` | Number of matching events |
| `$totalCostUsd` | `float` | Sum of `data['cost_usd']` |
| `$totalTokens` | `int` | Sum of `data['tokens']` |
| `$avgLatencyMs` | `float` | Average of `data['latency_ms']` |

---

## DynamicBag

Used to navigate underlying `$data` in `ExecutionEvent` or `RunSummary`.

| Feature | Description | Example |
|---|---|---|
| **Magic getters** | Dynamically look up keys | `$bag->getModel()` or `$bag->getPromptVersion()` |
| **Dot Notation**  | Deep access without null checks | `$bag->get('prompt.source', 'default')` |
| **Object Graph**  | Arrays become nested Bags | `$bag->getTokens()->getPrompt()` |

---

## Contracts (Extension Points)

| Interface | Purpose |
|---|---|
| `ExecutionStoreInterface` | Implement to create a custom backend |
| `StoreProviderInterface` | Implement to publish a named driver |
| `TrackingBuilderInterface` | Full public contract for the builder |
| `TrackingEngineInterface` | Full public contract for the engine |

---
[❮ Previous: Diagrams](diagrams.md) | [Next: Recording Events ❯](recording-events.md)
