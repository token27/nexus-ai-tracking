<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Core;

use function count;
use function is_array;
use function is_float;
use function is_int;

/**
 * Result of a metrics() query over a set of execution events.
 *
 * Intentionally lean — only universal numeric aggregates.
 * For breakdowns by model/language/etc., filter by the desired
 * value and call metrics() on each subset.
 *
 * @example
 *   $m = $tracker->query()->withData('model', 'gpt-4o')->metrics();
 *   echo $m->totalCostUsd;   // 1.245
 *   echo $m->totalTokens;    // 80000
 *   echo $m->avgLatencyMs;   // 312.4
 */
final readonly class QueryMetrics
{
    /**
     * @param int   $totalExecutions Number of matching events.
     * @param float $totalCostUsd    Sum of cost_usd across events.
     * @param int   $totalTokens     Sum of token counts across events (supports nested or flat).
     * @param float $avgLatencyMs    Average latency_ms across events.
     */
    public function __construct(
        public int $totalExecutions,
        public float $totalCostUsd,
        public int $totalTokens,
        public float $avgLatencyMs,
    ) {}

    /**
     * Build a QueryMetrics from a list of matching ExecutionEvents.
     *
     * Tokens resolution order:
     *   1. data['tokens'] is int → use directly
     *   2. data['tokens'] is array → sum all numeric values inside
     *   3. Neither → 0
     *
     * @param ExecutionEvent[] $events
     */
    public static function fromEvents(array $events): self
    {
        $totalExecutions = count($events);
        $totalCostUsd = 0.0;
        $totalTokens = 0;
        $totalLatencyMs = 0.0;

        foreach ($events as $event) {
            $totalCostUsd += (float) ($event->data['cost_usd'] ?? 0.0);
            $totalLatencyMs += (float) ($event->data['latency_ms'] ?? 0.0);
            $totalTokens += self::resolveTokens($event->data);
        }

        return new self(
            totalExecutions: $totalExecutions,
            totalCostUsd: $totalCostUsd,
            totalTokens: $totalTokens,
            avgLatencyMs: $totalExecutions > 0 ? $totalLatencyMs / $totalExecutions : 0.0,
        );
    }

    /**
     * Resolve token count from event data, supporting both flat int and nested array.
     *
     * @param array<string, mixed> $data
     */
    private static function resolveTokens(array $data): int
    {
        $raw = $data['tokens'] ?? 0;

        if (is_int($raw)) {
            return $raw;
        }

        if (is_array($raw)) {
            $sum = 0;
            foreach ($raw as $v) {
                if (is_int($v) || is_float($v)) {
                    $sum += (int) $v;
                }
            }
            return $sum;
        }

        return 0;
    }
}
