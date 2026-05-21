<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Store;

use Token27\NexusAI\Tracking\Contract\ExecutionStoreInterface;
use Token27\NexusAI\Tracking\Core\EventFilter;
use Token27\NexusAI\Tracking\Core\ExecutionEvent;
use Token27\NexusAI\Tracking\Core\QueryMetrics;
use Token27\NexusAI\Tracking\Core\RunSummary;

/**
 * No-op execution store — silently discards all operations.
 *
 * Use when tracking is optional or disabled:
 *   $tracker = TrackingEngine::null();
 *
 * The full API remains identical — no if-checks needed in calling code.
 */
final class NullExecutionStore implements ExecutionStoreInterface
{
    public function record(ExecutionEvent $event): void {}

    /** @return ExecutionEvent[] */
    public function findByRun(string $runId): array
    {
        return [];
    }

    /** @return ExecutionEvent[] */
    public function findEvents(EventFilter $filter, int $limit = 100, int $offset = 0): array
    {
        return [];
    }

    public function metrics(EventFilter $filter): QueryMetrics
    {
        return new QueryMetrics(0, 0.0, 0, 0.0);
    }

    /** @return RunSummary[] */
    public function runs(EventFilter $filter, int $limit = 20, int $offset = 0): array
    {
        return [];
    }
}
