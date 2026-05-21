<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Core;

/**
 * Fluent builder for the execution event $data payload.
 *
 * The data payload is a free-form array — use with() to set any key, including
 * nested arrays for structured data (tokens, prompt info, etc.).
 *
 * Convenience shortcuts (withModel, withCostUsd, etc.) delegate to with()
 * and cover the most common fields. Everything else goes through with() directly.
 *
 * @example
 *   $data = EventData::create()
 *       ->withModel('gpt-4o')
 *       ->withProvider('openai')
 *       ->with('tokens', ['prompt' => 1000, 'completion' => 250])
 *       ->with('prompt', ['identifier' => 'seo-v2', 'source' => 'file'])
 *       ->withCostUsd(0.05)
 *       ->withLatencyMs(1500);
 *
 *   $tracker->track(ExecutionEventType::STEP_COMPLETED, $runId)
 *       ->withData($data)
 *       ->record();
 */
final class EventData
{
    /** @var array<string, mixed> */
    private array $payload = [];

    private function __construct() {}

    // ─── Static entry ─────────────────────────────────────────────────────────

    /**
     * Start building an event data payload.
     */
    public static function create(): self
    {
        return new self();
    }

    // ─── Universal setter ─────────────────────────────────────────────────────

    /**
     * Set any key-value pair in the payload.
     *
     * Supports nested arrays for structured fields:
     *   ->with('tokens', ['prompt' => 1000, 'completion' => 250])
     *   ->with('prompt', ['identifier' => 'seo-v2', 'version' => '2.1.0'])
     */
    public function with(string $key, mixed $value): static
    {
        $this->payload[$key] = $value;

        return $this;
    }

    // ─── Common shortcuts ─────────────────────────────────────────────────────

    public function withModel(string $model): static
    {
        return $this->with('model', $model);
    }

    public function withProvider(string $provider): static
    {
        return $this->with('provider', $provider);
    }

    /**
     * Set token count — accepts an int (total) or an array (breakdown).
     *
     * @example
     *   ->withTokens(1250)
     *   ->withTokens(['prompt' => 1000, 'completion' => 250, 'cache_read' => 50])
     */
    /**
     * @param int|array<string, int> $tokens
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

    // ─── Merge ────────────────────────────────────────────────────────────────

    /**
     * Merge another EventData into this one (other's keys win on conflict).
     */
    public function merge(self $other): static
    {
        foreach ($other->payload as $key => $value) {
            $this->payload[$key] = $value;
        }

        return $this;
    }

    // ─── Read ─────────────────────────────────────────────────────────────────

    /**
     * Return the assembled payload as a plain array.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->payload;
    }

    /**
     * Check whether the payload contains a key.
     */
    public function has(string $key): bool
    {
        return isset($this->payload[$key]);
    }

    /**
     * Get a single value from the payload.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return $this->payload[$key] ?? $default;
    }
}
