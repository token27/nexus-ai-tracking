<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Core;

use function array_key_exists;
use function array_merge;

use DateTimeImmutable;

use function explode;
use function is_array;

use Token27\NexusAI\Tracking\Builder\EventFilterBuilder;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;

/**
 * Immutable filter for querying the execution store.
 *
 * Build via the fluent builder:
 *   $filter = EventFilter::create()
 *       ->withEventType(ExecutionEventType::STEP_COMPLETED)
 *       ->withLastPeriod('-7 days')
 *       ->withData('model', 'gpt-4o')
 *       ->withData('prompt.source', 'seo-article')
 *       ->build();
 *
 * Apply via the QueryBuilder:
 *   $events = $tracker->query()->withFilter($filter)->search();
 *
 * Combine multiple filters (AND merge):
 *   $events = $tracker->query()->withFilters([$filterA, $filterB])->search();
 *
 * All fields are optional — an empty filter matches every event.
 */
final readonly class EventFilter
{
    /**
     * @param array<int, array{path: string, value: mixed}> $dataFilters
     */
    private function __construct(
        private ?ExecutionEventType $eventType,
        private ?DateTimeImmutable $dateFrom,
        private ?DateTimeImmutable $dateTo,
        private array $dataFilters,
    ) {}

    // ─── Entry point ──────────────────────────────────────────────────────────

    /**
     * Start building a filter fluently.
     *
     * @example
     *   $filter = EventFilter::create()
     *       ->withData('model', 'gpt-4o')
     *       ->build();
     */
    public static function create(): EventFilterBuilder
    {
        return new EventFilterBuilder();
    }

    /**
     * Internal constructor — called by EventFilterBuilder::build().
     *
     * @internal
     * @param array<int, array{path: string, value: mixed}> $dataFilters
     */
    public static function fromParts(
        ?ExecutionEventType $eventType,
        ?DateTimeImmutable $dateFrom,
        ?DateTimeImmutable $dateTo,
        array $dataFilters,
    ): self {
        return new self($eventType, $dateFrom, $dateTo, $dataFilters);
    }

    // ─── Getters (for store adapters) ─────────────────────────────────────────

    public function getEventType(): ?ExecutionEventType
    {
        return $this->eventType;
    }

    public function getDateFrom(): ?DateTimeImmutable
    {
        return $this->dateFrom;
    }

    public function getDateTo(): ?DateTimeImmutable
    {
        return $this->dateTo;
    }

    /**
     * @return array<int, array{path: string, value: mixed}>
     */
    public function getDataFilters(): array
    {
        return $this->dataFilters;
    }

    /**
     * Whether this filter has any active conditions.
     */
    public function hasFilters(): bool
    {
        return $this->eventType !== null
            || $this->dateFrom !== null
            || $this->dateTo !== null
            || $this->dataFilters !== [];
    }

    // ─── Merge (AND logic) ────────────────────────────────────────────────────

    /**
     * Combine two filters using AND logic.
     *
     * - $other's eventType overrides $this if set.
     * - The most restrictive dateFrom/dateTo wins.
     * - Data filters are merged (all conditions from both apply).
     */
    public function merge(self $other): self
    {
        return new self(
            eventType: $other->eventType ?? $this->eventType,
            dateFrom: $this->mostRestrictiveDateFrom($other->dateFrom),
            dateTo: $this->mostRestrictiveDateTo($other->dateTo),
            dataFilters: array_merge($this->dataFilters, $other->dataFilters),
        );
    }

    // ─── Pure PHP matching (fallback for custom adapters) ────────────────────

    /**
     * Check whether a given event satisfies this filter.
     *
     * Store adapters may use native queries (e.g. SQLite json_extract) for
     * performance, but can always fall back to this pure PHP implementation.
     */
    public function matchesEvent(ExecutionEvent $event): bool
    {
        // Envelope conditions
        if ($this->eventType !== null && $event->eventType !== $this->eventType) {
            return false;
        }

        if ($this->dateFrom !== null && $event->timestamp < $this->dateFrom) {
            return false;
        }

        if ($this->dateTo !== null && $event->timestamp > $this->dateTo) {
            return false;
        }

        // Data conditions (dot-notation, ALL must match)
        foreach ($this->dataFilters as ['path' => $path, 'value' => $expected]) {
            $actual = $this->resolveDotPath($event->data, $path);
            if ($actual !== $expected) {
                return false;
            }
        }

        return true;
    }

    // ─── Internals ────────────────────────────────────────────────────────────

    /**
     * @param array<string, mixed> $data
     */
    private function resolveDotPath(array $data, string $dotPath): mixed
    {
        $parts = explode('.', $dotPath);
        $current = $data;

        foreach ($parts as $part) {
            if (!is_array($current) || !array_key_exists($part, $current)) {
                return null;
            }
            $current = $current[$part];
        }

        return $current;
    }

    private function mostRestrictiveDateFrom(?DateTimeImmutable $other): ?DateTimeImmutable
    {
        if ($this->dateFrom === null) {
            return $other;
        }

        if ($other === null) {
            return $this->dateFrom;
        }

        // Later dateFrom is more restrictive
        return $other > $this->dateFrom ? $other : $this->dateFrom;
    }

    private function mostRestrictiveDateTo(?DateTimeImmutable $other): ?DateTimeImmutable
    {
        if ($this->dateTo === null) {
            return $other;
        }

        if ($other === null) {
            return $this->dateTo;
        }

        // Earlier dateTo is more restrictive
        return $other < $this->dateTo ? $other : $this->dateTo;
    }
}
