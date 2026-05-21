<?php

/**
 * Example 5: Full Fluent Querying with QueryBuilder
 *
 * Demonstrates all QueryBuilder filter setters and terminal methods.
 * Run after example 02 so there is data in the SQLite store.
 */

require __DIR__ . '/../vendor/autoload.php';

use Token27\NexusAI\Tracking\Engine\TrackingEngine;
use Token27\NexusAI\Tracking\Core\EventData;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;

$dbPath = __DIR__ . '/data/tracking.sqlite';
$tracker = TrackingEngine::using('sqlite', $dbPath);

// ─── Seed some data ───────────────────────────────────────────────────────────
$runId = 'run-' . uniqid();

$tracker
    ->track(ExecutionEventType::CHAIN_STARTED, $runId)
    ->with('content_type', 'article')
    ->with('chain_name', 'seo-pipeline')
    ->with('language', 'en')
    ->record()
    ->track(ExecutionEventType::STEP_COMPLETED, $runId)
    ->withEventData(EventData::create()->withModel('gpt-4o')->withProvider('openai')
        ->withCostUsd(0.05)->withTokens(1250)->withLatencyMs(1500)->with('content_type', 'article'))
    ->record()
    ->track(ExecutionEventType::STEP_COMPLETED, $runId)
    ->withEventData(EventData::create()->withModel('claude-3.5-sonnet')->withProvider('anthropic')
        ->withCostUsd(0.03)->withTokens(900)->withLatencyMs(850)->with('content_type', 'article'))
    ->record()
    ->track(ExecutionEventType::CHAIN_COMPLETED, $runId)
    ->with('content_type', 'article')
    ->with('total_cost_usd', 0.08)
    ->with('total_tokens', 2150)
    ->with('total_latency_ms', 2350)
    ->record();

echo "Seeded 4 events for run: $runId\n\n";

// ─── 1. Metrics query with filters ───────────────────────────────────────────
$metrics = $tracker->query()
    ->withData('model', 'gpt-4o')
    ->withLastPeriod('-1 day')
    ->metrics();

echo "=== metrics() — gpt-4o, last 24h ===\n";
echo "  Executions:   {$metrics->totalExecutions}\n";
echo "  Total tokens: {$metrics->totalTokens}\n";
echo "  Total cost:  \${$metrics->totalCostUsd}\n";
echo "  Avg latency:  {$metrics->avgLatencyMs} ms\n\n";

// ─── 2. count() terminal ──────────────────────────────────────────────────────
$count = $tracker->query()->withLastPeriod('-1 day')->count();
echo "=== count() — all events, last 24h ===\n";
echo "  Total: $count\n\n";

// ─── 3. Dynamic Bag from search()  ───────────────────────────────────────────
$events = $tracker->query()
    ->withData('content_type', 'article')
    ->withLastPeriod('-7 days')
    ->search(limit: 2);

echo "=== search() — article, last 7d ===\n";
foreach ($events as $e) {
    echo "  Event {$e->id}: model=" . ($e->asBag()->getModel() ?? 'N/A') . "\n";
}
echo "\n";


// ─── 4. runs() logic ─────────────────────────────────────────────────────────
$runs = $tracker->query()->withLastPeriod('-1 day')->runs(limit: 5);
echo "=== runs(5) — last 24h ===\n";
foreach ($runs as $run) {
    echo "  - {$run->runId} | {$run->status->name}\n";
}
echo "\n";

// ─── 5. findByRun() ──────────────────────────────────────────────────────────
$runEvents = $tracker->query()->findByRun($runId);
echo "=== findByRun('$runId') ===\n";
foreach ($runEvents as $event) {
    echo "  [{$event->eventType->value}] {$event->id}\n";
}
echo "\n";

// ─── 6. One-liner from engine ─────────────────────────────────────────────────
$total = TrackingEngine::using('sqlite', $dbPath)
    ->query()
    ->withData('content_type', 'article')
    ->withLastPeriod('-30 days')
    ->count();

echo "=== One-liner count from engine ===\n";
echo "  Articles tracked (30d): $total\n";
