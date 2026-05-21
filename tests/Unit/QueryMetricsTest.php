<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Tests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Token27\NexusAI\Tracking\Core\ExecutionEvent;
use Token27\NexusAI\Tracking\Core\QueryMetrics;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;

final class QueryMetricsTest extends TestCase
{
    public function testFromEventsEmpty(): void
    {
        $result = QueryMetrics::fromEvents([]);

        static::assertSame(0, $result->totalExecutions);
        static::assertSame(0.0, $result->totalCostUsd);
        static::assertSame(0, $result->totalTokens);
        static::assertSame(0.0, $result->avgLatencyMs);
    }

    public function testFromEventsFlatTokens(): void
    {
        $events = [
            $this->createEvent(['tokens' => 1000, 'cost_usd' => 0.03, 'latency_ms' => 500.0]),
            $this->createEvent(['tokens' => 2000, 'cost_usd' => 0.06, 'latency_ms' => 700.0]),
        ];

        $result = QueryMetrics::fromEvents($events);

        static::assertSame(2, $result->totalExecutions);
        static::assertEqualsWithDelta(0.09, $result->totalCostUsd, 0.001);
        static::assertSame(3000, $result->totalTokens);
        static::assertEqualsWithDelta(600.0, $result->avgLatencyMs, 0.1);
    }

    public function testFromEventsNestedTokens(): void
    {
        $events = [
            $this->createEvent(['tokens' => ['prompt' => 1000, 'completion' => 250, 'cache_read' => 50]]),
            $this->createEvent(['tokens' => ['prompt' => 500, 'completion' => 100]]),
        ];

        $result = QueryMetrics::fromEvents($events);

        // 1300 + 600 = 1900
        static::assertSame(1900, $result->totalTokens);
    }

    public function testFromEventsMixedTokenTypes(): void
    {
        $events = [
            $this->createEvent(['tokens' => 500]),
            $this->createEvent(['tokens' => ['prompt' => 200, 'completion' => 100]]),
            $this->createEvent([]),
        ];

        $result = QueryMetrics::fromEvents($events);

        static::assertSame(800, $result->totalTokens);
    }

    public function testFromEventsWithMultipleEvents(): void
    {
        $events = [
            $this->createEvent(['tokens' => 500, 'cost_usd' => 0.01]),
            $this->createEvent(['tokens' => 300, 'cost_usd' => 0.008]),
        ];

        $result = QueryMetrics::fromEvents($events);

        static::assertSame(2, $result->totalExecutions);
        static::assertSame(800, $result->totalTokens);
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    /** @param array<string, mixed> $data */
    private function createEvent(array $data): ExecutionEvent
    {
        return new ExecutionEvent(
            id: uniqid('evt.'),
            runId: 'run-test',
            parentId: null,
            eventType: ExecutionEventType::PROMPT_EXECUTED,
            timestamp: new DateTimeImmutable(),
            data: $data,
        );
    }
}
