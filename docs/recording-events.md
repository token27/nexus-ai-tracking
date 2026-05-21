# Recording Events (`record()`)

Recording events is the primary "fire and forget" operation of `nexus-ai-tracking`. It is carried out entirely through the fluent builder API.

---

## 1. The Fluent EventBuilder

Use `->track()` to open a new event. It requires the base event type and the `runId`.

From there, chain `with*` setters to populate the payload, and close the chain with `->record()`.

```php
use Token27\NexusAI\Tracking\Engine\TrackingEngine;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;

$tracker = TrackingEngine::using('sqlite', $path);

$tracker
    ->track(ExecutionEventType::STEP_COMPLETED, 'run-001')
    ->withModel('gpt-4o')
    ->withCostUsd(0.05)
    ->withTokens(1250)
    ->withLatencyMs(1500)
    ->with('prompt', ['source' => 'web', 'length' => 500]) // Custom Dynamic Bag payload
    ->record();
```

Because `->record()` returns the parent `TrackingBuilder`, you can easily record multiple events in a single chained expression:

```php
$tracker
    ->track(ExecutionEventType::CHAIN_STARTED, $runId)
        ->with('content_type', 'article')
        ->record()
    ->track(ExecutionEventType::STEP_COMPLETED, $runId)
        ->withModel('gpt-4o')->withCostUsd(0.05)
        ->record()
    ->track(ExecutionEventType::CHAIN_COMPLETED, $runId)
        ->record();
```

---

## 2. Using EventData Value Objects

Sometimes you want to assemble payload data inside a layer (e.g. your OpenAI client), but actually record the event in a higher orchestrator layer (e.g. `nexus-ai-content`).

For this, use `EventData`. It is a standalone fluent builder that compiles down into an immutable array.

```php
use Token27\NexusAI\Tracking\Core\EventData;

// Inside your LLM service:
$payload = EventData::create()
    ->withModel('claude-3.5-sonnet')
    ->withProvider('anthropic')
    ->withCostUsd(0.03)
    ->withTokens(1000)
    ->withLatencyMs(850);

// Later, in the orchestrator:
$tracker
    ->track(ExecutionEventType::STEP_COMPLETED, $runId)
    ->withEventData($payload)
    ->record();
```

---

## 3. Auto-generation & Envelope Setters

By default, the `EventBuilder` automatically generates:

- A unique event `id`
- The current `timestamp`

You can explicitly override these, or specify a `parentId` to stack spans:

```php
$tracker
    ->track(ExecutionEventType::STEP_COMPLETED, $runId)
    ->withId('my-custom-id')
    ->withParentId('chain-event-id')
    ->withTimestamp(new DateTimeImmutable('-5 minutes'))
    ->record();
```

---

## 4. Reading Data

Once you log events via `->record()`, you can instantly read them using `->query()->search()`, or retrieve the extracted nested payload using `$event->asBag()` via the `DynamicBag` object-oriented wrapper.

---
[❮ Previous: Fluent API Reference](fluent-api.md) | [Next: Reading Events ❯](reading-events.md)
