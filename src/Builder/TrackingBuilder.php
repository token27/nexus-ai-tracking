<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Builder;

use Token27\NexusAI\Tracking\Contract\ExecutionStoreInterface;
use Token27\NexusAI\Tracking\Contract\TrackingBuilderInterface;
use Token27\NexusAI\Tracking\Core\EventFilter;
use Token27\NexusAI\Tracking\Core\ExecutionEvent;
use Token27\NexusAI\Tracking\Core\QueryMetrics;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;

/**
 * Fluent interface for recording and querying execution events.
 *
 * Created by TrackingEngine::using() or TrackingEngine::withStore().
 * All operations delegate to the underlying ExecutionStoreInterface.
 *
 * @example
 *   $tracker = TrackingEngine::using('sqlite', $path);
 *
 *   // Record
 *   $tracker->track(ExecutionEventType::STEP_COMPLETED, 'run-001')
 *       ->with('model', 'gpt-4o')
 *       ->with('tokens', ['prompt' => 1000, 'completion' => 250])
 *       ->record();
 *
 *   // Query
 *   $events = $tracker->query()->withData('model', 'gpt-4o')->search();
 *   $cost   = $tracker->query()->withData('model', 'gpt-4o')->totalCostUsd();
 */
final class TrackingBuilder implements TrackingBuilderInterface
{
    public function __construct(
        private readonly ExecutionStoreInterface $store,
    ) {}

    // ─── Event recording ─────────────────────────────────────────────────────

    /** */
    public function track(ExecutionEventType $type, string $runId): EventBuilder
    {
        return new EventBuilder($this, $type, $runId);
    }

    /** */
    public function record(ExecutionEvent $event): void
    {
        $this->store->record($event);
    }

    // ─── Querying ────────────────────────────────────────────────────────────

    /** */
    public function query(): QueryBuilder
    {
        return new QueryBuilder($this->store);
    }

    /** */
    public function findByRun(string $runId): array
    {
        return $this->store->findByRun($runId);
    }

    /** */
    public function findEvents(EventFilter $filter, int $limit = 100, int $offset = 0): array
    {
        return $this->store->findEvents($filter, $limit, $offset);
    }

    /** */
    public function metrics(EventFilter $filter): QueryMetrics
    {
        return $this->store->metrics($filter);
    }

    /** */
    public function runs(EventFilter $filter, int $limit = 20, int $offset = 0): array
    {
        return $this->store->runs($filter, $limit, $offset);
    }

    // ─── Introspection ────────────────────────────────────────────────────────

    /** */
    public function getStore(): ExecutionStoreInterface
    {
        return $this->store;
    }

    /** */
    public function getDriverClass(): string
    {
        return $this->store::class;
    }
}
