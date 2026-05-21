<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Tests\Unit;

use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

use function sprintf;

use Token27\NexusAI\Tracking\Core\EventFilter;
use Token27\NexusAI\Tracking\Core\ExecutionEvent;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;
use Token27\NexusAI\Tracking\Enum\RunStatus;
use Token27\NexusAI\Tracking\Store\SqliteExecutionStore;

#[RequiresPhpExtension('pdo_sqlite')]
final class SqliteExecutionStoreTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
    }

    public function testAutoCreatesSchema(): void
    {
        $store = new SqliteExecutionStore($this->pdo);

        $stmt = $this->pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='executions'");
        static::assertNotFalse($stmt);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        static::assertIsArray($result);
        static::assertSame('executions', $result['name']);
    }

    public function testRecordAndFindByRun(): void
    {
        $store = new SqliteExecutionStore($this->pdo);

        $store->record($this->createEvent('evt-1', 'run-001', ExecutionEventType::CHAIN_STARTED, '2026-05-15T10:00:00+00:00'));
        $store->record($this->createEvent('evt-2', 'run-001', ExecutionEventType::PROMPT_EXECUTED, '2026-05-15T10:00:01+00:00'));
        $store->record($this->createEvent('evt-3', 'run-002', ExecutionEventType::CHAIN_STARTED, '2026-05-15T10:01:00+00:00'));

        $results = $store->findByRun('run-001');

        static::assertCount(2, $results);
        static::assertSame('evt-1', $results[0]->id);
        static::assertSame('evt-2', $results[1]->id);
    }

    public function testFindByRunReturnsEmptyForUnknown(): void
    {
        $store = new SqliteExecutionStore($this->pdo);
        $results = $store->findByRun('nonexistent');
        static::assertSame([], $results);
    }

    public function testFindEventsByDataFilter(): void
    {
        $store = new SqliteExecutionStore($this->pdo);

        $store->record($this->createEvent('evt-1', 'run-1', ExecutionEventType::PROMPT_EXECUTED, '2026-05-15T10:00:00+00:00', [
            'content_type' => 'article',
            'model' => 'gpt-4o',
            'tokens' => 1000,
            'cost_usd' => 0.03,
        ]));

        $store->record($this->createEvent('evt-2', 'run-2', ExecutionEventType::PROMPT_EXECUTED, '2026-05-15T10:01:00+00:00', [
            'content_type' => 'social',
            'model' => 'gpt-4o-mini',
            'tokens' => 200,
            'cost_usd' => 0.005,
        ]));

        $filter = EventFilter::create()->withData('content_type', 'article')->build();
        $events = $store->findEvents($filter);

        static::assertCount(1, $events);
        static::assertSame('evt-1', $events[0]->id);
    }

    public function testFindEventsByNestedDataFilter(): void
    {
        $store = new SqliteExecutionStore($this->pdo);

        $store->record($this->createEvent('evt-1', 'run-1', ExecutionEventType::PROMPT_EXECUTED, '2026-05-15T10:00:00+00:00', [
            'tokens' => ['prompt' => 1000, 'completion' => 250],
            'prompt' => ['source' => 'seo-article', 'version' => '2.0.0'],
        ]));

        $store->record($this->createEvent('evt-2', 'run-2', ExecutionEventType::PROMPT_EXECUTED, '2026-05-15T10:01:00+00:00', [
            'tokens' => ['prompt' => 500],
            'prompt' => ['source' => 'social', 'version' => '1.0.0'],
        ]));

        // Filter by nested dot-notation path
        $filter = EventFilter::create()->withData('prompt.source', 'seo-article')->build();
        $events = $store->findEvents($filter);

        static::assertCount(1, $events);
        static::assertSame('evt-1', $events[0]->id);
        static::assertSame(1000, $events[0]->asBag()->getTokens()->getPrompt());
    }

    public function testMetricsByModel(): void
    {
        $store = new SqliteExecutionStore($this->pdo);

        $store->record($this->createEvent('evt-1', 'run-1', ExecutionEventType::PROMPT_EXECUTED, '2026-05-15T10:00:00+00:00', [
            'model' => 'gpt-4o',
            'tokens' => 1000,
            'cost_usd' => 0.03,
        ]));
        $store->record($this->createEvent('evt-2', 'run-2', ExecutionEventType::PROMPT_EXECUTED, '2026-05-15T10:01:00+00:00', [
            'model' => 'claude-3',
            'tokens' => 500,
            'cost_usd' => 0.01,
        ]));

        $filter = EventFilter::create()->withData('model', 'gpt-4o')->build();
        $metrics = $store->metrics($filter);

        static::assertSame(1, $metrics->totalExecutions);
        static::assertSame(1000, $metrics->totalTokens);
        static::assertEqualsWithDelta(0.03, $metrics->totalCostUsd, 0.001);
    }

    public function testMetricsByDateRange(): void
    {
        $store = new SqliteExecutionStore($this->pdo);

        $store->record($this->createEvent('evt-1', 'run-1', ExecutionEventType::PROMPT_EXECUTED, '2026-05-14T10:00:00+00:00'));
        $store->record($this->createEvent('evt-2', 'run-1', ExecutionEventType::PROMPT_EXECUTED, '2026-05-15T10:00:00+00:00'));
        $store->record($this->createEvent('evt-3', 'run-1', ExecutionEventType::PROMPT_EXECUTED, '2026-05-16T10:00:00+00:00'));

        $filter = EventFilter::create()
            ->withDateFrom(new DateTimeImmutable('2026-05-15T00:00:00+00:00'))
            ->withDateTo(new DateTimeImmutable('2026-05-15T23:59:59+00:00'))
            ->build();

        $metrics = $store->metrics($filter);
        static::assertSame(1, $metrics->totalExecutions);
    }

    public function testMetricsByEventType(): void
    {
        $store = new SqliteExecutionStore($this->pdo);

        $store->record($this->createEvent('evt-1', 'run-1', ExecutionEventType::CHAIN_STARTED, '2026-05-15T10:00:00+00:00'));
        $store->record($this->createEvent('evt-2', 'run-1', ExecutionEventType::PROMPT_EXECUTED, '2026-05-15T10:00:01+00:00'));
        $store->record($this->createEvent('evt-3', 'run-1', ExecutionEventType::CHAIN_COMPLETED, '2026-05-15T10:00:02+00:00'));

        $filter = EventFilter::create()->withEventType(ExecutionEventType::PROMPT_EXECUTED)->build();
        $metrics = $store->metrics($filter);

        static::assertSame(1, $metrics->totalExecutions);
    }

    public function testMetricsNoFilter(): void
    {
        $store = new SqliteExecutionStore($this->pdo);

        $store->record($this->createEvent('evt-1', 'run-1', ExecutionEventType::PROMPT_EXECUTED, '2026-05-15T10:00:00+00:00', [
            'tokens' => 500,
            'cost_usd' => 0.01,
        ]));
        $store->record($this->createEvent('evt-2', 'run-1', ExecutionEventType::PROMPT_EXECUTED, '2026-05-15T10:01:00+00:00', [
            'tokens' => 300,
            'cost_usd' => 0.008,
        ]));

        $filter = EventFilter::create()->build();
        $metrics = $store->metrics($filter);

        static::assertSame(2, $metrics->totalExecutions);
        static::assertSame(800, $metrics->totalTokens);
    }

    public function testRunsReturnsCorrectSummaries(): void
    {
        $store = new SqliteExecutionStore($this->pdo);

        $store->record($this->createEvent('evt-1', 'run-001', ExecutionEventType::CHAIN_STARTED, '2026-05-15T10:00:00+00:00', [
            'content_type' => 'article',
            'chain_name' => 'seo-chain',
        ]));
        $store->record($this->createEvent('evt-2', 'run-001', ExecutionEventType::PROMPT_EXECUTED, '2026-05-15T10:00:05+00:00', [
            'tokens' => 1000,
            'cost_usd' => 0.03,
            'latency_ms' => 500,
        ]));
        $store->record($this->createEvent('evt-3', 'run-001', ExecutionEventType::CHAIN_COMPLETED, '2026-05-15T10:00:10+00:00'));

        $store->record($this->createEvent('evt-4', 'run-002', ExecutionEventType::CHAIN_STARTED, '2026-05-15T11:00:00+00:00', [
            'content_type' => 'social',
        ]));

        $filter = EventFilter::create()->build();
        $summaries = $store->runs($filter);

        static::assertCount(2, $summaries);
        static::assertSame('run-002', $summaries[0]->runId);
        static::assertSame(RunStatus::RUNNING, $summaries[0]->status);
        static::assertSame('run-001', $summaries[1]->runId);
        static::assertSame(RunStatus::COMPLETED, $summaries[1]->status);
        static::assertSame(1, $summaries[1]->stepCount);
    }

    public function testRunsWithPagination(): void
    {
        $store = new SqliteExecutionStore($this->pdo);

        for ($i = 1; $i <= 5; $i++) {
            $store->record($this->createEvent(
                "evt-{$i}",
                "run-{$i}",
                ExecutionEventType::CHAIN_STARTED,
                sprintf('2026-05-15T%02d:00:00+00:00', $i),
            ));
        }

        $filter = EventFilter::create()->build();
        $page1 = $store->runs($filter, 2, 0);
        $page2 = $store->runs($filter, 2, 2);

        static::assertCount(2, $page1);
        static::assertCount(2, $page2);
        static::assertSame('run-5', $page1[0]->runId);
        static::assertSame('run-4', $page1[1]->runId);
        static::assertSame('run-3', $page2[0]->runId);
    }

    public function testRunsWithDataFilter(): void
    {
        $store = new SqliteExecutionStore($this->pdo);

        $store->record($this->createEvent('evt-1', 'run-article', ExecutionEventType::CHAIN_STARTED, '2026-05-15T10:00:00+00:00', [
            'content_type' => 'article',
        ]));
        $store->record($this->createEvent('evt-2', 'run-social', ExecutionEventType::CHAIN_STARTED, '2026-05-15T11:00:00+00:00', [
            'content_type' => 'social',
        ]));

        $filter = EventFilter::create()->withData('content_type', 'article')->build();
        $summaries = $store->runs($filter);

        static::assertCount(1, $summaries);
        static::assertSame('run-article', $summaries[0]->runId);
        static::assertSame('article', $summaries[0]->asBag()->get('content_type'));
    }

    public function testFailedRunStatus(): void
    {
        $store = new SqliteExecutionStore($this->pdo);

        $store->record($this->createEvent('evt-1', 'run-fail', ExecutionEventType::CHAIN_STARTED, '2026-05-15T10:00:00+00:00'));
        $store->record($this->createEvent('evt-2', 'run-fail', ExecutionEventType::CHAIN_FAILED, '2026-05-15T10:00:05+00:00'));

        $filter = EventFilter::create()->build();
        $summaries = $store->runs($filter);

        static::assertCount(1, $summaries);
        static::assertSame(RunStatus::FAILED, $summaries[0]->status);
        static::assertNotNull($summaries[0]->completedAt);
    }

    public function testFromPathCreatesDbFile(): void
    {
        $tmpPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'nexus_sqlite_test_' . uniqid() . '.sqlite';

        try {
            $store = SqliteExecutionStore::fromPath($tmpPath);
            $store->record($this->createEvent('evt-1', 'run-1', ExecutionEventType::CHAIN_STARTED, '2026-05-15T10:00:00+00:00'));

            static::assertFileExists($tmpPath);
            static::assertCount(1, $store->findByRun('run-1'));
        } finally {
            @unlink($tmpPath);
        }
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    /** @param array<string, mixed> $data */
    private function createEvent(
        string $id,
        string $runId,
        ExecutionEventType $type,
        string $timestamp,
        array $data = [],
    ): ExecutionEvent {
        return new ExecutionEvent(
            id: $id,
            runId: $runId,
            parentId: null,
            eventType: $type,
            timestamp: new DateTimeImmutable($timestamp),
            data: $data,
        );
    }
}
