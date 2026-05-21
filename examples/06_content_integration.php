<?php

/**
 * Example 6: nexus-ai-content Integration Pattern
 *
 * Shows how a ContentAINode would use nexus-ai-tracking in practice:
 * - Receive a store via WorkflowContext dependency injection
 * - Record the full chain lifecycle (started, steps, completed)
 * - Use dynamic nested data bags for structured metadata
 * - Query metrics at the end of the run
 */

require __DIR__ . '/../vendor/autoload.php';

use Token27\NexusAI\Tracking\Engine\TrackingEngine;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;

// ─── Simulated WorkflowContext ────────────────────────────────────────────────
// In a real nexus-ai-content node the store would be injected via $context->get()
$store = TrackingEngine::using('sqlite', __DIR__ . '/data/tracking.sqlite')->getStore();

// ContentAINode receives the store and wraps it
$tracker = TrackingEngine::withStore($store);

// ─── Simulated run metadata ───────────────────────────────────────────────────
$runId = 'content-run-' . uniqid();
$contentType = 'seo-article';
$language = 'en';

// ─── 1. Record chain start ────────────────────────────────────────────────────
$tracker
    ->track(ExecutionEventType::CHAIN_STARTED, $runId)
    ->withContentType($contentType)
    ->withChainName('seo-article-pipeline')
    ->withLanguage($language)
    ->record();

echo "[{$runId}] Chain started\n";

// ─── 2. Prompt execution step ─────────────────────────────────────────────────
$promptStart = microtime(true);

// ... (LLM call happens here) ...
usleep(50000); // simulate 50ms latency

$promptLatency = (microtime(true) - $promptStart) * 1000;

$tracker
    ->track(ExecutionEventType::PROMPT_EXECUTED, $runId)
    ->withModel('gpt-4o')
    ->withProvider('openai')
    ->withCostUsd(0.05)
    ->withTokens(['prompt' => 1000, 'completion' => 250])
    ->withLatencyMs(round($promptLatency, 2))
    ->with('prompt', ['version' => 'seo-v2.1']) // Nested dynamic metadata
    ->withContentType($contentType)
    ->withLanguage($language)
    ->record();

echo "[{$runId}] Prompt executed — 1250 tokens, \$0.05\n";

// ─── 3. Content generated step ────────────────────────────────────────────────
$tracker
    ->track(ExecutionEventType::CONTENT_GENERATED, $runId)
    ->withContentType($contentType)
    ->withLanguage($language)
    ->withCostUsd(0.00)
    ->withTokens(0)
    ->withLatencyMs(5.2)
    ->record();

echo "[{$runId}] Content generated\n";

// ─── 4. Chain completed ───────────────────────────────────────────────────────
$tracker
    ->track(ExecutionEventType::CHAIN_COMPLETED, $runId)
    ->withContentType($contentType)
    ->with('total_cost_usd', 0.05)
    ->with('total_tokens', 1250)
    ->with('total_latency_ms', round($promptLatency + 5.2, 2))
    ->record();

echo "[{$runId}] Chain completed\n\n";

// ─── 5. Post-run metrics query ────────────────────────────────────────────────
$metrics = $tracker->query()
    ->withData('content_type', $contentType)
    ->withLastPeriod('-1 day')
    ->metrics();

echo "=== Post-run Metrics (last 24h, seo-article) ===\n";
echo "  Executions:      {$metrics->totalExecutions}\n";
echo "  Total tokens:    {$metrics->totalTokens}\n";
echo "  Total cost (USD):\${$metrics->totalCostUsd}\n";
echo "  Avg latency (ms):{$metrics->avgLatencyMs}\n\n";

// ─── 6. Inspect the full event chain ─────────────────────────────────────────
$events = $tracker->query()->findByRun($runId);
echo "=== Event chain for run ===\n";
foreach ($events as $event) {
    echo "  [{$event->eventType->value}] {$event->id}\n";
}
