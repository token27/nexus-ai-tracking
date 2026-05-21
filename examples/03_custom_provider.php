<?php

/**
 * Example 3: Custom Storage Provider Integration
 *
 * Demonstrates how to create a custom ExecutionStoreInterface,
 * wrap it in a StoreProvider, and register it with the TrackingEngine.
 */

require __DIR__ . '/../vendor/autoload.php';

use Token27\NexusAI\Tracking\Contract\ExecutionStoreInterface;
use Token27\NexusAI\Tracking\Contract\StoreProviderInterface;
use Token27\NexusAI\Tracking\Core\EventFilter;
use Token27\NexusAI\Tracking\Core\ExecutionEvent;
use Token27\NexusAI\Tracking\Core\QueryMetrics;
use Token27\NexusAI\Tracking\Engine\TrackingEngine;

// ─── 1. Implement Custom Store ───────────────────────────────────────────────
class MemoryDebugStore implements ExecutionStoreInterface
{
    private array $events = [];

    public function record(ExecutionEvent $event): void
    {
        $this->events[] = $event;
        echo "[DebugStore] Recorded event: {$event->id}\n";
    }

    public function findByRun(string $runId): array
    {
        return array_values(array_filter(
            $this->events,
            static fn(ExecutionEvent $e) => $e->runId === $runId
        ));
    }

    public function findEvents(EventFilter $filter, int $limit = 100, int $offset = 0): array
    {
        $matched = array_filter(
            $this->events,
            static fn(ExecutionEvent $e) => $filter->matchesEvent($e)
        );

        return array_slice(array_values($matched), $offset, $limit);
    }

    public function metrics(EventFilter $filter): QueryMetrics
    {
        $matched = array_filter(
            $this->events,
            static fn(ExecutionEvent $e) => $filter->matchesEvent($e)
        );

        return QueryMetrics::fromEvents(array_values($matched));
    }

    public function runs(EventFilter $filter, int $limit = 50, int $offset = 0): array
    {
        // Simplistic implementation for demonstration
        return [];
    }
}

// ─── 2. Implement Provider Factory ──────────────────────────────────────────
class DebugStoreProvider implements StoreProviderInterface
{
    public function supports(string $driver): bool
    {
        return $driver === 'memory-debug';
    }

    public function create(string $driver, ?string $path = null): ExecutionStoreInterface
    {
        return new MemoryDebugStore(); // $path can be used for connection string
    }
}

// ─── 3. Register Provider and Use Engine ────────────────────────────────────

$engine = TrackingEngine::withProvider(new DebugStoreProvider());

$tracker = $engine->make('memory-debug');

$tracker->track(\Token27\NexusAI\Tracking\Enum\ExecutionEventType::STEP_COMPLETED, 'run-01')
    ->withModel('gpt-4o')
    ->withCostUsd(0.05)
    ->record();

$metrics = $tracker->query()->withData('model', 'gpt-4o')->metrics();

echo "\nTotal Cost Recorded: \${$metrics->totalCostUsd}\n";
