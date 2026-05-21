<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Token27\NexusAI\Tracking\Builder\QueryBuilder;
use Token27\NexusAI\Tracking\Builder\TrackingBuilder;
use Token27\NexusAI\Tracking\Core\QueryMetrics;
use Token27\NexusAI\Tracking\Core\RunSummary;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;
use Token27\NexusAI\Tracking\Store\InMemoryExecutionStore;

final class QueryBuilderTest extends TestCase
{
    private InMemoryExecutionStore $store;
    private TrackingBuilder $tracker;

    protected function setUp(): void
    {
        $this->store = new InMemoryExecutionStore();
        $this->tracker = new TrackingBuilder($this->store);
    }

    public function testQueryReturnsQueryBuilder(): void
    {
        static::assertInstanceOf(QueryBuilder::class, $this->tracker->query());
    }

    public function testMetricsReturnsQueryMetrics(): void
    {
        $result = $this->tracker->query()->metrics();

        static::assertInstanceOf(QueryMetrics::class, $result);
        static::assertSame(0, $result->totalExecutions);
    }

    public function testMetricsCountsRecordedEvents(): void
    {
        $runId = 'run-agg-001';

        $this->tracker
            ->track(ExecutionEventType::STEP_COMPLETED, $runId)
            ->withModel('gpt-4o')->withCostUsd(0.05)->withTokens(1000)->withLatencyMs(500)
            ->withContentType('article')
            ->record();
        $this->tracker
            ->track(ExecutionEventType::STEP_COMPLETED, $runId)
            ->withModel('gpt-4o')->withCostUsd(0.03)->withTokens(800)->withLatencyMs(400)
            ->withContentType('article')
            ->record();

        $result = $this->tracker->query()
            ->withData('model', 'gpt-4o')
            ->withData('content_type', 'article')
            ->metrics();

        static::assertSame(2, $result->totalExecutions);
        static::assertEqualsWithDelta(0.08, $result->totalCostUsd, 0.001);
        static::assertSame(1800, $result->totalTokens);
    }

    public function testCountReturnsIntegerTotalExecutions(): void
    {
        $runId = 'run-count-001';

        $this->tracker->track(ExecutionEventType::STEP_COMPLETED, $runId)
            ->withModel('claude-3.5-sonnet')->withCostUsd(0.02)->withTokens(500)->withLatencyMs(300)
            ->record();

        $count = $this->tracker->query()->withData('model', 'claude-3.5-sonnet')->count();

        static::assertSame(1, $count);
    }

    public function testRunsReturnsRunSummaryArray(): void
    {
        $this->tracker->track(ExecutionEventType::CHAIN_STARTED, 'run-list-001')
            ->withContentType('article')->record();

        $runs = $this->tracker->query()->runs(5);

        static::assertIsArray($runs);
        if (!empty($runs)) {
            static::assertInstanceOf(RunSummary::class, $runs[0]);
        }
    }

    public function testSearchReturnsEventsForRun(): void
    {
        $runId = 'run-search-001';

        $this->tracker->track(ExecutionEventType::STEP_COMPLETED, $runId)
            ->withModel('gpt-4o')->record();
        $this->tracker->track(ExecutionEventType::STEP_COMPLETED, $runId)
            ->withModel('claude-3.5-sonnet')->record();

        $events = $this->tracker->query()->findByRun($runId);

        static::assertCount(2, $events);
        static::assertSame($runId, $events[0]->runId);
        static::assertSame($runId, $events[1]->runId);
    }

    public function testWithLastPeriodSetsDateFrom(): void
    {
        $runId = 'run-period-001';

        $this->tracker->track(ExecutionEventType::STEP_COMPLETED, $runId)
            ->withModel('gpt-4o')->withCostUsd(0.05)->withTokens(1000)->withLatencyMs(500)
            ->record();

        // Filter last 1 day — should find the event we just recorded
        $count = $this->tracker->query()->withLastPeriod('-1 day')->count();
        static::assertGreaterThanOrEqual(1, $count);
    }

    public function testFiltersAreAccumulatedCorrectly(): void
    {
        // Two events with different models
        $this->tracker->track(ExecutionEventType::STEP_COMPLETED, 'run-filter-001')
            ->withModel('gpt-4o')->withContentType('article')->record();

        $this->tracker->track(ExecutionEventType::STEP_COMPLETED, 'run-filter-002')
            ->withModel('claude-3.5-sonnet')->withContentType('article')->record();

        // Filter only gpt-4o
        $gptCount = $this->tracker->query()->withData('model', 'gpt-4o')->count();
        $claudeCount = $this->tracker->query()->withData('model', 'claude-3.5-sonnet')->count();

        static::assertSame(1, $gptCount);
        static::assertSame(1, $claudeCount);
    }
}
