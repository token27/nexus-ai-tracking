<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Builder;

use DateTimeImmutable;
use Token27\NexusAI\Tracking\Contract\ExecutionStoreInterface;
use Token27\NexusAI\Tracking\Core\EventFilter;
use Token27\NexusAI\Tracking\Core\ExecutionEvent;
use Token27\NexusAI\Tracking\Core\QueryMetrics;
use Token27\NexusAI\Tracking\Core\RunSummary;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;

/**
 * Fluent query builder for event searching, metrics, and run listing.
 *
 * Returned by TrackingBuilder::query(). Accumulates conditions via fluent
 * setters and executes via terminal methods: search(), first(), count(),
 * metrics(), runs(), findByRun().
 *
 * Supports both inline conditions and pre-built EventFilter injection via
 * withFilter() / withFilters().
 *
 * @example
 *   // Full fluent chain:
 *   $events = TrackingEngine::using('sqlite', $path)
 *       ->query()
 *       ->withEventType(ExecutionEventType::STEP_COMPLETED)
 *       ->withData('model', 'gpt-4o')
 *       ->withLastPeriod('-7 days')
 *       ->search();
 *
 *   // With pre-built filter:
 *   $filter = EventFilter::create()->withData('env', 'production')->build();
 *   $events = $tracker->query()->withFilter($filter)->search();
 *
 *   // Multiple pre-built filters (AND merge):
 *   $events = $tracker->query()
 *       ->withFilters([$filterA, $filterB])
 *       ->withData('model', 'gpt-4o')
 *       ->search();
 */
final class QueryBuilder
{
    /** @var EventFilterBuilder Internal builder for inline conditions */
    private EventFilterBuilder $filterBuilder;

    /** @var EventFilter[] Pre-built filters to merge */
    private array $externalFilters = [];

    public function __construct(
        private readonly ExecutionStoreInterface $store,
    ) {
        $this->filterBuilder = new EventFilterBuilder();
    }

    // ─── Inline filter setters ────────────────────────────────────────────────

    /**
     * Filter by event type discriminator.
     */
    public function withEventType(ExecutionEventType $type): static
    {
        $this->filterBuilder->withEventType($type);

        return $this;
    }

    /**
     * Filter events from this datetime forward (inclusive).
     */
    public function withDateFrom(DateTimeImmutable $from): static
    {
        $this->filterBuilder->withDateFrom($from);

        return $this;
    }

    /**
     * Filter events up to this datetime (inclusive).
     */
    public function withDateTo(DateTimeImmutable $to): static
    {
        $this->filterBuilder->withDateTo($to);

        return $this;
    }

    /**
     * Convenience: filter from a relative period (e.g. '-7 days', '-1 month').
     */
    public function withLastPeriod(string $modifier): static
    {
        $this->filterBuilder->withLastPeriod($modifier);

        return $this;
    }

    /**
     * Filter by an arbitrary data key using dot-notation.
     *
     * Multiple calls accumulate as AND conditions.
     *
     * @example
     *   ->withData('model', 'gpt-4o')
     *   ->withData('prompt.source', 'seo-article')
     *   ->withData('tokens.prompt', 1000)
     */
    public function withData(string $dotPath, mixed $value): static
    {
        $this->filterBuilder->withData($dotPath, $value);

        return $this;
    }

    // ─── Convenience shortcuts ────────────────────────────────────────────────

    public function withModel(string $model): static
    {
        return $this->withData('model', $model);
    }

    public function withProvider(string $provider): static
    {
        return $this->withData('provider', $provider);
    }

    public function withContentType(string $type): static
    {
        return $this->withData('content_type', $type);
    }

    // ─── Pre-built filter injection ───────────────────────────────────────────

    /**
     * Inject a pre-built EventFilter (AND-merged with inline conditions).
     */
    public function withFilter(EventFilter $filter): static
    {
        $this->externalFilters[] = $filter;

        return $this;
    }

    /**
     * Inject multiple pre-built EventFilters (all AND-merged).
     *
     * @param EventFilter[] $filters
     */
    public function withFilters(array $filters): static
    {
        foreach ($filters as $filter) {
            $this->externalFilters[] = $filter;
        }

        return $this;
    }

    // ─── Terminal methods ─────────────────────────────────────────────────────

    /**
     * Search for events matching the accumulated conditions.
     *
     * @return ExecutionEvent[]
     */
    public function search(int $limit = 100, int $offset = 0): array
    {
        return $this->store->findEvents($this->buildFilter(), $limit, $offset);
    }

    /**
     * Return the first event matching the conditions, or null.
     */
    public function first(): ?ExecutionEvent
    {
        $results = $this->search(limit: 1);

        return $results[0] ?? null;
    }

    /**
     * Count events matching the accumulated conditions.
     */
    public function count(): int
    {
        return $this->metrics()->totalExecutions;
    }

    /**
     * Compute aggregate metrics for matching events.
     */
    public function metrics(): QueryMetrics
    {
        return $this->store->metrics($this->buildFilter());
    }

    /**
     * List run summaries matching the conditions, ordered by startedAt DESC.
     *
     * @return RunSummary[]
     */
    public function runs(int $limit = 20, int $offset = 0): array
    {
        return $this->store->runs($this->buildFilter(), $limit, $offset);
    }

    /**
     * Find all events for a specific run ID (direct lookup, ignores filters).
     *
     * @return ExecutionEvent[]
     */
    public function findByRun(string $runId): array
    {
        return $this->store->findByRun($runId);
    }

    // ─── Convenience terminals ────────────────────────────────────────────────

    /**
     * Total cost in USD for matching events.
     */
    public function totalCostUsd(): float
    {
        return $this->metrics()->totalCostUsd;
    }

    /**
     * Total token count for matching events.
     */
    public function totalTokens(): int
    {
        return $this->metrics()->totalTokens;
    }

    // ─── Internal ─────────────────────────────────────────────────────────────

    /**
     * Build the final EventFilter by merging inline conditions + external filters.
     */
    private function buildFilter(): EventFilter
    {
        $filter = $this->filterBuilder->build();

        // Merge all external filters (AND logic)
        foreach ($this->externalFilters as $external) {
            $filter = $filter->merge($external);
        }

        return $filter;
    }
}
