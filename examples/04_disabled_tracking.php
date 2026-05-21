<?php

/**
 * Example 4: Safely Disable Tracking (Null Object Pattern)
 *
 * When tracking is optional (e.g. in nexus-ai-content), use TrackingEngine::null()
 * to get a no-op tracker. The API surface is identical — no if-checks needed.
 */

require __DIR__ . '/../vendor/autoload.php';

use Token27\NexusAI\Tracking\Engine\TrackingEngine;
use Token27\NexusAI\Tracking\Core\EventData;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;

// Tracking disabled — returns a NullExecutionStore under the hood
$tracker = TrackingEngine::null();

echo "Driver: " . $tracker->getDriverClass() . "\n";
echo "All operations are silently discarded.\n\n";

$runId = 'run-' . uniqid();

// The full fluent API works identically — no errors, no side effects
$tracker
    ->track(ExecutionEventType::CHAIN_STARTED, $runId)
    ->with('content_type', 'article')
    ->with('chain_name', 'seo-pipeline')
    ->record()
    ->track(ExecutionEventType::STEP_COMPLETED, $runId)
    ->withEventData(
        EventData::create()
            ->withModel('gpt-4o')
            ->withCostUsd(999.99)
            ->withTokens(1_000_000)
    )
    ->record()
    ->track(ExecutionEventType::CHAIN_COMPLETED, $runId)
    ->record();

echo "Recorded 3 events — but since tracking is disabled:\n";
echo "  Runs returned: " . count($tracker->query()->runs()) . " (expected: 0)\n";
echo "  Events in run: " . count($tracker->query()->findByRun($runId)) . " (expected: 0)\n";
