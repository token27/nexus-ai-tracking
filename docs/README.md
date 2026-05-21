# Nexus AI Tracking Documentation

Welcome to the official documentation for `nexus-ai-tracking` — auditing, traceability, and cost control for the Nexus AI ecosystem.

---

## Documentation Index

| Document | Contents |
|---|---|
| [Installation](installation.md) | Requirements and zero-config quickstart |
| [Architecture](architecture.md) | Component design and pattern overview |
| [Diagrams](diagrams.md) | Mermaid flow diagrams for every layer |
| [Fluent API Reference](fluent-api.md) | Complete method reference for every class |
| [Recording Events](recording-events.md) | `EventBuilder`, `EventData`, and schemas |
| [Reading Events](reading-events.md) | `QueryBuilder` and all filter/terminal methods |
| [Backends (Stores)](backends.md) | Built-in drivers + custom backend extension |
| [Testing](testing.md) | In-memory store and SQLite-in-memory for tests |
| [Contributing](contributing.md) | QA standards and contribution workflow |

---

## Quick Overview

The full API is **fluent end-to-end** — from initialization to recording to querying.

### Recording

```php
use Token27\NexusAI\Tracking\Engine\TrackingEngine;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;

$tracker = TrackingEngine::using('sqlite', '/var/data/tracking.sqlite');

$tracker
    ->track(ExecutionEventType::CHAIN_STARTED, $runId)
    ->withContentType('article')->withChainName('seo-pipeline')
    ->record()
    ->track(ExecutionEventType::STEP_COMPLETED, $runId)
    ->withModel('gpt-4o')->withCostUsd(0.05)->withTokens(1250)->withLatencyMs(1500)
    ->record()
    ->track(ExecutionEventType::CHAIN_COMPLETED, $runId)
    ->withTotalCostUsd(0.05)->withTotalTokens(1250)
    ->record();
```

### Querying

```php
// Fluent query with filters:
$result = $tracker->query()
    ->withModel('gpt-4o')
    ->withLastPeriod('-7 days')
    ->aggregate();

echo "Tokens this week: {$result->totalTokens}";
echo "Cost this week: \${$result->totalCostUsd}";

// One-liner run lookup:
$events = TrackingEngine::using('sqlite', $path)->findByRun('run-uuid-001');
```

### Null (Disable Tracking)

```php
// Identical API — all operations are silently discarded:
$tracker = TrackingEngine::null();
```

### Custom Backend

```php
// Inject any custom store:
$tracker = TrackingEngine::withStore(new MyMySqlStore($pdo));

// Or register as a named driver via a provider:
$tracker = TrackingEngine::withProvider(new MyRedisProvider())
    ->make('redis', 'my-cluster:6379');
```

---

> See [Diagrams](diagrams.md) for Mermaid visualizations of every flow.
> See [Fluent API Reference](fluent-api.md) for complete method tables.

---
[Next: Installation ❯](installation.md)
