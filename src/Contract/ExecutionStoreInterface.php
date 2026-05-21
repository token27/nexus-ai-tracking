<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Contract;

use Token27\NexusAI\Tracking\Core\EventFilter;
use Token27\NexusAI\Tracking\Core\ExecutionEvent;
use Token27\NexusAI\Tracking\Core\QueryMetrics;
use Token27\NexusAI\Tracking\Core\RunSummary;

/**
 * Append-only execution store for tracking AI content generation runs.
 *
 * Implementations MUST guarantee:
 * - Thread-safety on record() (file locking, transactions, etc.)
 * - Append-only semantics (events are never updated or deleted)
 * - Chronological ordering in findByRun() results
 *
 * Custom adapters need only implement this interface to integrate
 * seamlessly with the full fluent API. Use EventFilter::matchesEvent()
 * as a pure-PHP fallback for filtering when native queries are unavailable.
 *
 * @example
 *   class RedisExecutionStore implements ExecutionStoreInterface { ... }
 *
 *   $tracker = TrackingEngine::withStore(new RedisExecutionStore($redis));
 *   $events  = $tracker->query()->withData('model', 'gpt-4o')->search();
 */
interface ExecutionStoreInterface
{
    /**
     * Record an execution event (append-only, fire and forget).
     *
     * MUST be thread-safe (file locking / database transaction).
     */
    public function record(ExecutionEvent $event): void;

    /**
     * Find all events belonging to a specific run, ordered by timestamp ASC.
     *
     * @return ExecutionEvent[]
     */
    public function findByRun(string $runId): array;

    /**
     * Find events matching the filter, ordered by timestamp ASC.
     *
     * @return ExecutionEvent[]
     */
    public function findEvents(EventFilter $filter, int $limit = 100, int $offset = 0): array;

    /**
     * Compute aggregate metrics (cost, tokens, latency) for matching events.
     */
    public function metrics(EventFilter $filter): QueryMetrics;

    /**
     * List run summaries for runs that contain at least one event matching
     * the filter, ordered by startedAt DESC.
     *
     * @return RunSummary[]
     */
    public function runs(EventFilter $filter, int $limit = 20, int $offset = 0): array;
}
