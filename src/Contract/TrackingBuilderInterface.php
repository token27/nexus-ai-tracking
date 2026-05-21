<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Contract;

use Token27\NexusAI\Tracking\Builder\EventBuilder;
use Token27\NexusAI\Tracking\Builder\QueryBuilder;
use Token27\NexusAI\Tracking\Core\EventFilter;
use Token27\NexusAI\Tracking\Core\ExecutionEvent;
use Token27\NexusAI\Tracking\Core\QueryMetrics;
use Token27\NexusAI\Tracking\Core\RunSummary;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;

/**
 * Fluent interface for recording and querying execution events.
 *
 * @example
 *   // Record
 *   $tracker->track(ExecutionEventType::STEP_COMPLETED, $runId)
 *       ->with('model', 'gpt-4o')
 *       ->with('tokens', ['prompt' => 1000, 'completion' => 250])
 *       ->record();
 *
 *   // Query
 *   $events = $tracker->query()
 *       ->withData('model', 'gpt-4o')
 *       ->withLastPeriod('-7 days')
 *       ->search();
 */
interface TrackingBuilderInterface
{
    // ─── Event recording ─────────────────────────────────────────────────────

    /**
     * Start building a fluent event for the given run.
     * Call ->record() on the returned EventBuilder to persist.
     */
    public function track(ExecutionEventType $type, string $runId): EventBuilder;

    /**
     * Record a pre-built ExecutionEvent directly.
     */
    public function record(ExecutionEvent $event): void;

    // ─── Querying ────────────────────────────────────────────────────────────

    /**
     * Start a fluent query builder.
     * Accumulate conditions then call a terminal: search(), first(), count(), metrics(), runs().
     */
    public function query(): QueryBuilder;

    /**
     * Find all events belonging to a specific run.
     *
     * @return ExecutionEvent[]
     */
    public function findByRun(string $runId): array;

    /**
     * Find events matching a pre-built filter.
     *
     * @return ExecutionEvent[]
     */
    public function findEvents(EventFilter $filter, int $limit = 100, int $offset = 0): array;

    /**
     * Compute aggregate metrics for events matching a pre-built filter.
     */
    public function metrics(EventFilter $filter): QueryMetrics;

    /**
     * List run summaries for runs matching a pre-built filter.
     *
     * @return RunSummary[]
     */
    public function runs(EventFilter $filter, int $limit = 20, int $offset = 0): array;

    // ─── Introspection ────────────────────────────────────────────────────────

    /**
     * Return the underlying store for DI injection (e.g. into WorkflowContext).
     */
    public function getStore(): ExecutionStoreInterface;

    /**
     * Return the driver class name for introspection/debugging.
     *
     * @return class-string<ExecutionStoreInterface>
     */
    public function getDriverClass(): string;
}
