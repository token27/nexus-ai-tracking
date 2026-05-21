<?php

/**
 * Example 1: Zero-Config (JSONL) — Full Fluent API
 *
 * The simplest use case. Uses the JSON Lines store
 * and the new ->track() builder for zero-boilerplate recording.
 */

require __DIR__ . '/../vendor/autoload.php';

use Token27\NexusAI\Tracking\Engine\TrackingEngine;
use Token27\NexusAI\Tracking\Core\EventData;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;

$storagePath = __DIR__ . '/data/tracking';
if (!is_dir($storagePath)) {
    mkdir($storagePath, 0777, true);
}

$tracker = TrackingEngine::using('jsonfile', $storagePath);
$runId = 'run-' . uniqid();

echo "Tracker initialized. Driver: " . $tracker->getDriverClass() . "\n";

// ─── Fluent one-liner ────────────────────────────────────────────────────────
$tracker
    ->track(ExecutionEventType::STEP_COMPLETED, $runId)
    ->withModel('gpt-4o')
    ->withProvider('openai')
    ->withCostUsd(0.05)
    ->withTokens(1250)
    ->withLatencyMs(1500)
    // Custom dynamic metadata using the universal with() method
    ->with('prompt', ['content' => 'Hello ! How are you?', 'version' => 'v2.1'])
    ->with('language', 'en')
    ->with('content_type', 'article')
    ->record();

echo "Event recorded for run: $runId\n\n";

// ─── EventData VO ────────────────────────────────────────────────────────────
$data = EventData::create()
    ->withModel('claude-3.5-sonnet')
    ->withProvider('anthropic')
    ->withCostUsd(0.03)
    ->withTokens(900)
    ->withLatencyMs(720)
    ->with('content_type', 'article');

$tracker
    ->track(ExecutionEventType::STEP_COMPLETED, $runId)
    ->withEventData($data)
    ->record();

echo "Second event recorded via EventData VO.\n\n";

// ─── List runs using the fluent Query API ────────────────────────────────────
$runs = $tracker->query()->runs(limit: 5);
echo "Latest runs:\n";
foreach ($runs as $run) {
    echo "  - {$run->runId} | {$run->status->name} | {$run->startedAt->format('Y-m-d H:i:s')}\n";
    // DynamicBag allows nested data retrieval
    echo "      Model payload hint: " . $run->asBag()->getModel() . "\n";
}
