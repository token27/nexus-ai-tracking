<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Builder;

use DateTimeImmutable;
use Token27\NexusAI\Tracking\Core\EventData;
use Token27\NexusAI\Tracking\Core\ExecutionEvent;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;

use function uniqid;

/**
 * Fluent builder for recording a single ExecutionEvent.
 *
 * Returned by TrackingBuilder::track(). Call ->record() to persist.
 * Auto-generates event ID and timestamp if not set.
 *
 * The primary setter is with() — accepts any key/value pair, including
 * nested arrays for structured data. Convenience shortcuts (withModel,
 * withCostUsd, etc.) delegate to with().
 *
 * @example
 *   TrackingEngine::using('sqlite', $path)
 *       ->track(ExecutionEventType::STEP_COMPLETED, $runId)
 *       ->with('model', 'gpt-4o')
 *       ->with('provider', 'openai')
 *       ->with('tokens', ['prompt' => 1000, 'completion' => 250])
 *       ->with('prompt', ['identifier' => 'seo-v2', 'source' => 'file'])
 *       ->with('cost_usd', 0.05)
 *       ->with('latency_ms', 1500)
 *       ->record();
 *
 *   // Using an EventData VO:
 *   $data = EventData::create()
 *       ->withModel('gpt-4o')
 *       ->withCostUsd(0.05)
 *       ->withTokens(1250);
 *
 *   $tracker->track(ExecutionEventType::STEP_COMPLETED, $runId)
 *       ->withEventData($data)
 *       ->record();
 */
final class EventBuilder
{
    private string $id;

    private ?string $parentId = null;

    private DateTimeImmutable $timestamp;

    /** @var array<string, mixed> */
    private array $data = [];

    public function __construct(
        private readonly \Token27\NexusAI\Tracking\Contract\TrackingBuilderInterface $parent,
        private readonly ExecutionEventType $eventType,
        private readonly string $runId,
    ) {
        $this->id = uniqid('evt.', true);
        $this->timestamp = new DateTimeImmutable();
    }

    // ─── Event envelope ───────────────────────────────────────────────────────

    /**
     * Override the auto-generated event ID.
     */
    public function withId(string $id): static
    {
        $this->id = $id;

        return $this;
    }

    /**
     * Set the parent event ID for nested span tracking.
     */
    public function withParentId(string $parentId): static
    {
        $this->parentId = $parentId;

        return $this;
    }

    /**
     * Override the auto-generated timestamp.
     */
    public function withTimestamp(DateTimeImmutable $timestamp): static
    {
        $this->timestamp = $timestamp;

        return $this;
    }

    // ─── Universal data setter ────────────────────────────────────────────────

    /**
     * Set any key-value pair in the event data payload.
     *
     * Supports nested arrays:
     *   ->with('tokens', ['prompt' => 1000, 'completion' => 250])
     *   ->with('prompt', ['identifier' => 'seo-v2', 'version' => '2.1.0'])
     */
    public function with(string $key, mixed $value): static
    {
        $this->data[$key] = $value;

        return $this;
    }

    /**
     * Merge a pre-built EventData payload into this event's data.
     *
     *   $data = EventData::create()->withModel('gpt-4o')->withCostUsd(0.05);
     *   $builder->withEventData($data)->record();
     */
    public function withEventData(EventData $eventData): static
    {
        foreach ($eventData->toArray() as $key => $value) {
            $this->data[$key] = $value;
        }

        return $this;
    }

    // ─── Convenience shortcuts ────────────────────────────────────────────────

    public function withModel(string $model): static
    {
        return $this->with('model', $model);
    }

    public function withProvider(string $provider): static
    {
        return $this->with('provider', $provider);
    }

    /**
     * @param int|array<string, int> $tokens Flat total or nested breakdown
     */
    public function withTokens(int|array $tokens): static
    {
        return $this->with('tokens', $tokens);
    }

    public function withCostUsd(float $costUsd): static
    {
        return $this->with('cost_usd', $costUsd);
    }

    public function withLatencyMs(float $latencyMs): static
    {
        return $this->with('latency_ms', $latencyMs);
    }

    public function withContentType(string $contentType): static
    {
        return $this->with('content_type', $contentType);
    }

    public function withChainName(string $chainName): static
    {
        return $this->with('chain_name', $chainName);
    }

    public function withLanguage(string $language): static
    {
        return $this->with('language', $language);
    }

    // ─── Terminal ─────────────────────────────────────────────────────────────

    /**
     * Build the ExecutionEvent and persist it to the store.
     *
     * Returns the parent TrackingBuilder to allow fluent multi-event chaining.
     */
    public function record(): \Token27\NexusAI\Tracking\Contract\TrackingBuilderInterface
    {
        $event = clone $this->build();

        $this->parent->getStore()->record($event);

        return $this->parent;
    }

    /**
     * Build the ExecutionEvent without persisting it.
     */
    public function build(): ExecutionEvent
    {
        return new ExecutionEvent(
            id: $this->id,
            runId: $this->runId,
            parentId: $this->parentId,
            eventType: $this->eventType,
            timestamp: $this->timestamp,
            data: $this->data,
        );
    }
}
