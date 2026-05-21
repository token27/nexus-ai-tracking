<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Core;

use DateTimeImmutable;
use DateTimeInterface;

use function is_array;
use function json_encode;

use JsonException;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;

/**
 * Immutable value object representing a single execution event.
 *
 * Each event is append-only: once recorded, it is never mutated.
 * The $data array carries the full dynamic payload — model, cost, tokens,
 * latency, prompt info, or any other arbitrary nested structure.
 *
 * @example
 *   // Record
 *   $event = $builder->build();
 *
 *   // Navigate with OO fluent API
 *   $event->asBag()->getModel();                  // 'gpt-4o'
 *   $event->asBag()->getTokens()->getPrompt();    // 1000
 *   $event->asBag()->get('prompt.source');        // 'seo-article'
 *
 *   // Serialize
 *   $event->asArray();   // raw data array
 *   $event->asJson();    // JSON string of data
 *   $event->toArray();   // full event envelope (id, runId, timestamp…)
 */
final readonly class ExecutionEvent
{
    /**
     * @param string               $id        Unique event identifier.
     * @param string               $runId     Groups events belonging to the same run.
     * @param string|null          $parentId  Optional parent event for nested spans.
     * @param ExecutionEventType   $eventType Discriminator for the kind of event.
     * @param DateTimeImmutable    $timestamp When this event occurred.
     * @param array<string, mixed> $data      Arbitrary dynamic payload.
     */
    public function __construct(
        public string $id,
        public string $runId,
        public ?string $parentId,
        public ExecutionEventType $eventType,
        public DateTimeImmutable $timestamp,
        public array $data,
    ) {}

    // ─── Result access ────────────────────────────────────────────────────────

    /**
     * Wrap data in a DynamicBag for fluent OO navigation.
     *
     * @example
     *   $event->asBag()->getModel();
     *   $event->asBag()->getTokens()->getPrompt();
     *   $event->asBag()->get('prompt.source');
     */
    public function asBag(): DynamicBag
    {
        return DynamicBag::from($this->data);
    }

    /**
     * Return the raw data array.
     *
     * @return array<string, mixed>
     */
    public function asArray(): array
    {
        return $this->data;
    }

    /**
     * Encode data as a JSON string.
     *
     * @throws JsonException On encoding failure.
     */
    public function asJson(int $flags = 0): string
    {
        return json_encode($this->data, $flags | JSON_THROW_ON_ERROR);
    }

    // ─── Serialization ────────────────────────────────────────────────────────

    /**
     * Serialize the full event envelope to a plain array (suitable for storage).
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'run_id' => $this->runId,
            'parent_id' => $this->parentId,
            'event_type' => $this->eventType->value,
            'timestamp' => $this->timestamp->format(DateTimeInterface::ATOM),
            'data' => $this->data,
        ];
    }

    /**
     * Reconstruct an ExecutionEvent from a plain array (e.g. decoded JSON from storage).
     *
     * @param array<string, mixed> $raw
     */
    public static function fromArray(array $raw): self
    {
        return new self(
            id: (string) ($raw['id'] ?? ''),
            runId: (string) ($raw['run_id'] ?? ''),
            parentId: isset($raw['parent_id']) ? (string) $raw['parent_id'] : null,
            eventType: ExecutionEventType::from((string) ($raw['event_type'] ?? '')),
            timestamp: new DateTimeImmutable((string) ($raw['timestamp'] ?? 'now')),
            data: is_array($raw['data'] ?? null) ? $raw['data'] : [],
        );
    }
}
