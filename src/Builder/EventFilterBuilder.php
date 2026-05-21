<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Builder;

use DateTimeImmutable;
use Token27\NexusAI\Tracking\Core\EventFilter;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;

/**
 * Fluent builder that produces an immutable EventFilter.
 *
 * Obtained via EventFilter::create(). Call build() to finalise.
 *
 * @example
 *   $filter = EventFilter::create()
 *       ->withEventType(ExecutionEventType::STEP_COMPLETED)
 *       ->withLastPeriod('-7 days')
 *       ->withData('model', 'gpt-4o')
 *       ->withData('prompt.source', 'seo-article')
 *       ->build();
 */
final class EventFilterBuilder
{
    private ?ExecutionEventType $eventType = null;

    private ?DateTimeImmutable $dateFrom = null;

    private ?DateTimeImmutable $dateTo = null;

    /** @var list<array{path: string, value: mixed}> */
    private array $dataFilters = [];

    public function __construct() {}

    // ─── Envelope filters ─────────────────────────────────────────────────────

    /**
     * Filter by event type discriminator.
     */
    public function withEventType(ExecutionEventType $type): static
    {
        $this->eventType = $type;

        return $this;
    }

    /**
     * Filter events from this datetime forward (inclusive).
     */
    public function withDateFrom(DateTimeImmutable $from): static
    {
        $this->dateFrom = $from;

        return $this;
    }

    /**
     * Filter events up to this datetime (inclusive).
     */
    public function withDateTo(DateTimeImmutable $to): static
    {
        $this->dateTo = $to;

        return $this;
    }

    /**
     * Convenience: filter from a relative period (e.g. '-7 days', '-1 month').
     *
     * Sets dateFrom relative to the current time.
     */
    public function withLastPeriod(string $modifier): static
    {
        $this->dateFrom = new DateTimeImmutable($modifier);

        return $this;
    }

    // ─── Data filters ─────────────────────────────────────────────────────────

    /**
     * Add a filter on an arbitrary data field using dot-notation.
     *
     * Multiple calls accumulate as AND conditions.
     * Nested paths are supported: 'prompt.source', 'tokens.prompt', etc.
     *
     * @example
     *   ->withData('model', 'gpt-4o')
     *   ->withData('prompt.source', 'seo-article')
     *   ->withData('tokens.cache_read', 50)
     */
    public function withData(string $dotPath, mixed $value): static
    {
        $this->dataFilters[] = ['path' => $dotPath, 'value' => $value];

        return $this;
    }

    // ─── Terminal ─────────────────────────────────────────────────────────────

    /**
     * Build and return the immutable EventFilter.
     */
    public function build(): EventFilter
    {
        return EventFilter::fromParts(
            eventType: $this->eventType,
            dateFrom: $this->dateFrom,
            dateTo: $this->dateTo,
            dataFilters: $this->dataFilters,
        );
    }
}
