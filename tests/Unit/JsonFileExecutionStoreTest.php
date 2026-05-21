<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Tests\Unit;

use DateTimeImmutable;
use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function sprintf;

use Token27\NexusAI\Tracking\Core\EventFilter;
use Token27\NexusAI\Tracking\Core\ExecutionEvent;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;
use Token27\NexusAI\Tracking\Enum\RunStatus;
use Token27\NexusAI\Tracking\Store\JsonFileExecutionStore;

final class JsonFileExecutionStoreTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'nexus_jsonl_test_' . uniqid();
        mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
    }

    public function testRecordAndFindByRun(): void
    {
        $store = new JsonFileExecutionStore($this->tempDir);

        $store->record($this->createEvent('evt-1', 'run-001', ExecutionEventType::CHAIN_STARTED, '2026-05-15T10:00:00+00:00'));
        $store->record($this->createEvent('evt-2', 'run-001', ExecutionEventType::PROMPT_EXECUTED, '2026-05-15T10:00:01+00:00'));
        $store->record($this->createEvent('evt-3', 'run-002', ExecutionEventType::CHAIN_STARTED, '2026-05-15T10:01:00+00:00'));

        $results = $store->findByRun('run-001');

        static::assertCount(2, $results);
        static::assertSame('evt-1', $results[0]->id);
        static::assertSame('evt-2', $results[1]->id);
    }

    public function testFindByRunReturnsEmptyForUnknownRun(): void
    {
        $store = new JsonFileExecutionStore($this->tempDir);
        $results = $store->findByRun('nonexistent-run');
        static::assertSame([], $results);
    }

    public function testFindEventsByDataFilter(): void
    {
        $store = new JsonFileExecutionStore($this->tempDir);

        $store->record($this->createEvent('evt-1', 'run-1', ExecutionEventType::PROMPT_EXECUTED, '2026-05-15T10:00:00+00:00', [
            'content_type' => 'article',
            'model' => 'gpt-4o',
            'tokens' => 1000,
            'cost_usd' => 0.03,
        ]));
        $store->record($this->createEvent('evt-2', 'run-2', ExecutionEventType::PROMPT_EXECUTED, '2026-05-15T10:01:00+00:00', [
            'content_type' => 'social',
            'model' => 'gpt-4o',
            'tokens' => 200,
            'cost_usd' => 0.005,
        ]));

        $filter = EventFilter::create()->withData('content_type', 'article')->build();
        $events = $store->findEvents($filter);

        static::assertCount(1, $events);
        static::assertSame('evt-1', $events[0]->id);
    }

    public function testMetricsByDateFilter(): void
    {
        $store = new JsonFileExecutionStore($this->tempDir);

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

    public function testRunsReturnsCorrectOrder(): void
    {
        $store = new JsonFileExecutionStore($this->tempDir);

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
    }

    public function testRunsWithPagination(): void
    {
        $store = new JsonFileExecutionStore($this->tempDir);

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

    public function testDailyPartitioning(): void
    {
        $store = new JsonFileExecutionStore($this->tempDir);

        $store->record($this->createEvent('evt-1', 'run-1', ExecutionEventType::CHAIN_STARTED, '2026-05-14T10:00:00+00:00'));
        $store->record($this->createEvent('evt-2', 'run-2', ExecutionEventType::CHAIN_STARTED, '2026-05-15T10:00:00+00:00'));

        $files = glob($this->tempDir . DIRECTORY_SEPARATOR . '2026-05' . DIRECTORY_SEPARATOR . '*.jsonl');
        static::assertNotFalse($files);
        static::assertCount(2, $files);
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

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            /** @var SplFileInfo $item */
            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }

        rmdir($dir);
    }
}
