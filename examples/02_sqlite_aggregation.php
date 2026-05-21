<?php

/**
 * Example 2: SQLite Storage with Fluent Querying
 *
 * Demonstrates the SQLite execution store implementation with EventFilter
 * fluent querying.
 */

require __DIR__ . '/../vendor/autoload.php';

use Token27\NexusAI\Tracking\Engine\TrackingEngine;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;

$dbPath = __DIR__ . '/data/tracking.sqlite';
$tracker = TrackingEngine::using('sqlite', $dbPath);

// ─── Record some sample events ───────────────────────────────────────────────
$tracker->track(ExecutionEventType::STEP_COMPLETED, 'run-sql-01')
    ->with('content_type', 'article')
    ->with('chain_name', 'seo-article')
    ->with('model', 'gpt-4o')
    ->with('cost_usd', 0.05)
    ->with('tokens', 1200)
    ->with('latency_ms', 1200)
    ->record();

$tracker->track(ExecutionEventType::STEP_COMPLETED, 'run-sql-02')
    ->with('content_type', 'social')
    ->with('chain_name', 'twitter-thread')
    ->with('model', 'gpt-4o-mini')
    ->with('cost_usd', 0.003)
    ->with('tokens', 250)
    ->with('latency_ms', 400)
    ->record();

$tracker->track(ExecutionEventType::STEP_COMPLETED, 'run-sql-03')
    ->with('content_type', 'article')
    ->with('chain_name', 'seo-article')
    ->with('model', 'claude-3.5-sonnet')
    ->with('cost_usd', 0.06)
    ->with('tokens', 1500)
    ->with('latency_ms', 1400)
    ->record();

// ─── Querying with Full Fluent API ──────────────────────────────────────────

// Scenario 1: Total metrics for all "article" generation
$metrics = $tracker->query()
    ->withData('content_type', 'article')
    ->metrics();

echo "=== Total Metrics: Content Type 'article' ===\n";
echo "Total Executions: {$metrics->totalExecutions}\n";
echo "Total Cost:       \${$metrics->totalCostUsd}\n";
echo "Total Tokens:     {$metrics->totalTokens}\n";
echo "Avg Latency:      {$metrics->avgLatencyMs} ms\n\n";

// Scenario 2: Find specific runs dynamically
$runs = $tracker->query()
    ->withData('model', 'gpt-4o')
    ->runs();

echo "=== Runs using gpt-4o ===\n";
foreach ($runs as $run) {
    // DynamicBag makes nested data extraction intuitive
    $chainName = $run->asBag()->get('chain_name');
    echo "Run ID: {$run->runId} (Chain: {$chainName})\n";
    echo "Cost: \${$run->totalCostUsd} | Tokens: {$run->totalTokens}\n\n";
}

// Scenario 3: Event stream for a specific run parameter
$events = $tracker->query()
    ->withData('chain_name', 'twitter-thread')
    ->search();

echo "=== Events for 'twitter-thread' ===\n";
foreach ($events as $event) {
    echo "Event ID: {$event->id}\n";
    echo "Model: " . $event->asBag()->get('model') . "\n";
    // Full JSON representation
    echo "Data payload: " . $event->asJson() . "\n";
}
