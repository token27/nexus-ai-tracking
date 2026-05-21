<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Core;

use function array_key_exists;
use function count;
use function explode;
use function is_array;
use function json_encode;

use JsonException;

use function lcfirst;
use function strlen;
use function strtolower;
use function substr;

/**
 * Recursive, read-only wrapper for arbitrary nested data arrays.
 *
 * Used internally by ExecutionEvent::asBag() and RunSummary::asBag() to provide
 * fluent, object-style navigation over the free-form $data payload.
 *
 * DO NOT instantiate directly — use ExecutionEvent::asBag() or DynamicBag::from().
 *
 * Navigation rules:
 *   - getFoo()        → $data['foo']  (scalar → returned as-is)
 *   - getFoo()        → $data['foo']  (array  → returned as DynamicBag)
 *   - get('a.b.c')    → $data['a']['b']['c']  (dot-notation, any depth)
 *   - has('a.b')      → bool
 *
 * @example
 *   $bag = $event->asBag();
 *
 *   $bag->getModel();                        // 'gpt-4o'
 *   $bag->getTokens()->getPrompt();          // 1000
 *   $bag->getPrompt()->getSource();          // 'seo-article'
 *   $bag->get('prompt.source');              // 'seo-article'
 *   $bag->has('tokens.cache_read');          // true|false
 *   $bag->toArray();                         // raw array
 *   $bag->toJson();                          // JSON string
 */
final class DynamicBag
{
    /** @param array<string, mixed> $data */
    private function __construct(
        private readonly array $data,
    ) {}

    /**
     * Create a DynamicBag from a plain array.
     *
     * @param array<string, mixed> $data
     */
    public static function from(array $data): self
    {
        return new self($data);
    }

    // ─── Magic navigation ─────────────────────────────────────────────────────

    /**
     * Maps getXxx() calls to $data['xxx'] lookups.
     *
     * - Returns a new DynamicBag when the value is an array.
     * - Returns the scalar value as-is otherwise.
     * - Returns null when the key does not exist.
     *
     * Key derivation: strips leading 'get' prefix and lowercases first char.
     *   getFoo()        → 'foo'
     *   getMyField()    → 'myField'  (camelCase preserved for non-snake keys)
     *   getPromptSource() → 'prompt_source' (auto snake_case fallback)
     *
     * @param list<mixed> $args Ignored — getters take no parameters.
     */
    public function __call(string $name, array $args): mixed
    {
        if (strlen($name) > 3 && str_starts_with($name, 'get')) {
            $key = lcfirst(substr($name, 3));
            return $this->resolveKey($key);
        }

        return null;
    }

    // ─── Dot-notation access ──────────────────────────────────────────────────

    /**
     * Access a nested value using dot-notation path.
     *
     * @example
     *   $bag->get('prompt.source');        // $data['prompt']['source']
     *   $bag->get('tokens.prompt');        // $data['tokens']['prompt']
     *   $bag->get('missing', 'default');   // 'default'
     */
    public function get(string $dotPath, mixed $default = null): mixed
    {
        $value = $this->resolveDotPath($dotPath);

        if ($value === null) {
            return $default;
        }

        return is_array($value) ? new self($value) : $value;
    }

    /**
     * Check whether a dot-notation path exists and is non-null.
     *
     * @example
     *   $bag->has('tokens.cache_read');  // true|false
     */
    public function has(string $dotPath): bool
    {
        return $this->resolveDotPath($dotPath) !== null;
    }

    // ─── Conversion ───────────────────────────────────────────────────────────

    /**
     * Return the raw underlying data array.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * Encode the data as a JSON string.
     *
     * @throws JsonException On encoding failure.
     */
    public function toJson(int $flags = 0): string
    {
        return json_encode($this->data, $flags | JSON_THROW_ON_ERROR);
    }

    /**
     * Number of top-level keys in the bag.
     */
    public function count(): int
    {
        return count($this->data);
    }

    /**
     * JSON string representation (for string casts / echo).
     */
    public function __toString(): string
    {
        try {
            return $this->toJson();
        } catch (JsonException) {
            return '{}';
        }
    }

    // ─── Internals ────────────────────────────────────────────────────────────

    /**
     * Resolve a top-level key, trying camelCase and snake_case variants.
     *
     * Priority:
     *   1. Exact match (e.g. 'myField')
     *   2. snake_case conversion (e.g. 'myField' → 'my_field')
     */
    private function resolveKey(string $key): mixed
    {
        // 1. Exact match
        if (array_key_exists($key, $this->data)) {
            $value = $this->data[$key];
            return is_array($value) ? new self($value) : $value;
        }

        // 2. snake_case fallback: promptSource → prompt_source
        $replaced = preg_replace('/[A-Z]/', '_$0', $key);
        $snake = strtolower($replaced ?? '');
        if (array_key_exists($snake, $this->data)) {
            $value = $this->data[$snake];
            return is_array($value) ? new self($value) : $value;
        }

        return null;
    }

    /**
     * Traverse nested arrays via dot-notation, returning the raw value.
     */
    private function resolveDotPath(string $dotPath): mixed
    {
        $parts = explode('.', $dotPath);
        $current = $this->data;

        foreach ($parts as $part) {
            if (!is_array($current) || !array_key_exists($part, $current)) {
                return null;
            }
            $current = $current[$part];
        }

        return $current;
    }
}
