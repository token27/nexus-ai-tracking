# Backends (Stores)

`nexus-ai-tracking` allows persisting events into multiple destinations thanks to the use of the `TrackingRegistry` and the `ExecutionStoreInterface`.

Currently, the ecosystem includes **4 native backends**:

| Backend | Driver alias | Description |
|---|---|---|
| **JSON Lines** | `jsonfile`, `json` | (Default). Writes files in `.jsonl` format. Ideal for massive deployments without a database where logs will be processed with analytics tools in batches. |
| **SQLite** | `sqlite` | Unified storage in a `.sqlite` file. Full functionality and real support for aggregation queries via SQLite natively parsing variables from `.data`. |
| **In-Memory** | `memory`, `inmemory` | An array in RAM. Used recurrently for unit tests or ephemeral scripts where permanent disk saving is not wanted. |
| **Null Storage** | `null` | The *no-op*. Used as a placeholder. Discards all events and returns empty results. Applied with `TrackingEngine::null()`. |

## Using the Backends

The system supports fluent initialization thanks to `TrackingEngine::using(driver, path)`:

### Driver: JSON Lines

```php
$tracker = TrackingEngine::using('jsonfile', '/path/logs');
$tracker->track(...)->record();
```

*(Note: Generates files partitioned by year and month inside the directory, e.g.: `2026-05.jsonl`).*

### Driver: SQLite

```php
$tracker = TrackingEngine::using('sqlite', '/path/data.sqlite');
$tracker->track(...)->record();
$metrics = $tracker->query()->withData('model', 'gpt-4o')->metrics();
```

### Driver: In-Memory

```php
$tracker = TrackingEngine::using('memory');
$tracker->track(...)->record();
```

## Creating Custom Backends

Unlike older versions, thanks to the Nexus Ecosystem pattern, you can extend the backends to store data in cloud services or different database engines without recompiling the core library.

1. Implement `ExecutionStoreInterface`.
2. Implement `StoreProviderInterface`.
3. Inject it with `TrackingEngine::withProvider()`.

```php
// See directory examples/03_custom_provider.php
$engine = TrackingEngine::withProvider(new MyRedisProvider());
$tracker = $engine->make('redis', 'localhost:6379');
```

---
[❮ Previous: Reading Events](reading-events.md) | [Next: Testing ❯](testing.md)
