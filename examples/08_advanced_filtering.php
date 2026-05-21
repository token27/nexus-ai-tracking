<?php

/**
 * Example 8: Advanced Reading and Searching Events
 *
 * This example focuses exclusively on advanced `query()` mechanics,
 * combining deep filtering, EventFilters, and extracting information from RunSummaries.
 */

require __DIR__ . '/../vendor/autoload.php';

use Token27\NexusAI\Tracking\Engine\TrackingEngine;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;
use Token27\NexusAI\Tracking\Core\EventFilter;

$tracker = TrackingEngine::using('sqlite', __DIR__ . '/data/tracking.sqlite');

// ─── Seed Data ────────────────────────────────────────────────────────────────
$tracker
    ->track(ExecutionEventType::STEP_COMPLETED, 'run-' . uniqid())
    ->withModel('gpt-4o')->with('content_type', 'marketing')->withCostUsd(0.50)->record()
    ->track(ExecutionEventType::STEP_COMPLETED, 'run-' . uniqid())
    ->withModel('claude-3')->with('content_type', 'coding')->withCostUsd(0.01)->record()
    ->track(ExecutionEventType::STEP_COMPLETED, 'run-' . uniqid())
    ->withModel('claude-3')->with('content_type', 'marketing')->withCostUsd(0.02)->record();

// ─── 1. Deep Query with Extracted Dynamic Bags ────────────────────────────────
echo "=== Searching for Deep Filters ===\n";

$events = $tracker->query()
    ->withData('model', 'claude-3')
    ->withData('content_type', 'marketing')
    ->withLastPeriod('-1 day')
    ->search(); // Returns array of ExecutionEvents

// ExecutionEvents contain the DynamicBag API to easily read dynamic payload structures without warnings
foreach ($events as $event) {
    echo "Event: {$event->id}\n";
    echo "  - Model: " . $event->asBag()->getModel() . "\n";
    echo "  - UseCase: " . $event->asBag()->getContentType() . "\n";
    echo "  - Cost: $" . $event->asBag()->getCostUsd() . "\n";
}
echo "\n";

// ─── 2. Fetch First Result Only ───────────────────────────────────────────────
echo "=== Fetch First Result Only ===\n";

$firstEvent = $tracker->query()
    ->withData('content_type', 'marketing')
    ->first(); // Returns ?ExecutionEvent

if ($firstEvent) {
    echo "Found first marketing event: {$firstEvent->id} using {$firstEvent->asBag()->getModel()}\n";
}
echo "\n";

// ─── 3. Paginated Runs with Extracted Details ─────────────────────────────────
echo "=== Paginated Run Logs ===\n";

// A run is created combining all STEPs inside the same Execution, making tracking state intuitive.
// runs() parses the chain of events to extract durations, statuses, and costs
$runs = $tracker->query()->runs(limit: 5, offset: 0);

foreach ($runs as $run) {
    echo "Run {$run->runId}:\n";
    echo "  - Status:   {$run->status->value}\n";
    echo "  - Time:     {$run->startedAt->format('H:i:s')} to " . ($run->completedAt ? $run->completedAt->format('H:i:s') : 'running') . "\n";
    echo "  - Duration: {$run->totalLatencyMs} ms\n";
    echo "  - Steps:    {$run->stepCount}\n";
    echo "  - Meta:     " . $run->asBag()->getContentType() . "\n"; // Run summaries also inherit data via Dynamic Bags
}
echo "\n";

// ─── 4. Pre-built Immmutable Filters ──────────────────────────────────────────
echo "=== Immutable Filter Reusability ===\n";

// With EventFilters, you can construct queries in one domain, 
// and execute them later in different queries without repeating criteria.
$marketingFilter = EventFilter::create()
    ->withEventType(ExecutionEventType::STEP_COMPLETED)
    ->withData('content_type', 'marketing')
    ->withLastPeriod('-7 days')
    ->build();

// Use the filter to count
$totalMarketingEvents = $tracker->query()->withFilter($marketingFilter)->count();
echo "Total marketing events (last 7 days): {$totalMarketingEvents}\n";

// Use the exact SAME filter to calculate metrics
$metrics = $tracker->query()->withFilter($marketingFilter)->metrics();
echo "Total marketing cost: \${$metrics->totalCostUsd}\n";
echo "Total marketing tokens: {$metrics->totalTokens}\n";
