<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Tests\Integration;

use DateTimeImmutable;

use function extension_loaded;

use FilesystemIterator;
use Generator;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Token27\NexusAI\Tracking\Builder\TrackingBuilder;
use Token27\NexusAI\Tracking\Contract\ExecutionStoreInterface;
use Token27\NexusAI\Tracking\Core\EventFilter;
use Token27\NexusAI\Tracking\Core\ExecutionEvent;
use Token27\NexusAI\Tracking\Engine\TrackingEngine;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;
use Token27\NexusAI\Tracking\Enum\RunStatus;
use Token27\NexusAI\Tracking\Exception\InvalidDriverException;
use Token27\NexusAI\Tracking\Registry\TrackingRegistry;
use Token27\NexusAI\Tracking\Store\InMemoryExecutionStore;
use Token27\NexusAI\Tracking\Store\JsonFileExecutionStore;
use Token27\NexusAI\Tracking\Store\NullExecutionStore;
use Token27\NexusAI\Tracking\Store\SqliteExecutionStore;

/**
 * Integration tests that run the same scenario against ALL backends
 * to verify behavioral parity.
 */
final class ExecutionStoreIntegrationTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'nexus_integration_test_' . uniqid();
        mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
    }

    /**
     * @return Generator<string, array{ExecutionStoreInterface}>
     */
    public static function storeProvider(): Generator
    {
        $tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'nexus_provider_' . uniqid();
        mkdir($tempDir, 0755, true);

        yield 'InMemory' => [new InMemoryExecutionStore()];
        yield 'JsonFile' => [new JsonFileExecutionStore($tempDir . DIRECTORY_SEPARATOR . 'jsonl')];

        if (extension_loaded('pdo_sqlite')) {
            yield 'SQLite' => [new SqliteExecutionStore(new PDO('sqlite::memory:'))];
        }
    }

    #[DataProvider('storeProvider')]
    public function testFullLifecycle(ExecutionStoreInterface $store): void
    {
        // 1. Record a complete chain execution
        $store->record(new ExecutionEvent(
            id: 'evt-001',
            runId: 'run-lifecycle',
            parentId: null,
            eventType: ExecutionEventType::CHAIN_STARTED,
            timestamp: new DateTimeImmutable('2026-05-15T10:00:00+00:00'),
            data: ['content_type' => 'article', 'chain_name' => 'seo-article', 'language' => 'es'],
        ));
        $store->record(new ExecutionEvent(
            id: 'evt-002',
            runId: 'run-lifecycle',
            parentId: 'evt-001',
            eventType: ExecutionEventType::STEP_STARTED,
            timestamp: new DateTimeImmutable('2026-05-15T10:00:01+00:00'),
            data: ['step' => 'outline'],
        ));
        $store->record(new ExecutionEvent(
            id: 'evt-003',
            runId: 'run-lifecycle',
            parentId: 'evt-002',
            eventType: ExecutionEventType::PROMPT_EXECUTED,
            timestamp: new DateTimeImmutable('2026-05-15T10:00:02+00:00'),
            data: [
                'model' => 'gpt-4o',
                'tokens' => 1500,
                'cost_usd' => 0.045,
                'latency_ms' => 850,
                'content_type' => 'article',
                'language' => 'es',
            ],
        ));
        $store->record(new ExecutionEvent(
            id: 'evt-004',
            runId: 'run-lifecycle',
            parentId: 'evt-001',
            eventType: ExecutionEventType::STEP_COMPLETED,
            timestamp: new DateTimeImmutable('2026-05-15T10:00:03+00:00'),
            data: ['step' => 'outline', 'latency_ms' => 900],
        ));
        $store->record(new ExecutionEvent(
            id: 'evt-005',
            runId: 'run-lifecycle',
            parentId: null,
            eventType: ExecutionEventType::CHAIN_COMPLETED,
            timestamp: new DateTimeImmutable('2026-05-15T10:00:10+00:00'),
            data: [],
        ));

        // 2. Verify findByRun
        $events = $store->findByRun('run-lifecycle');
        static::assertCount(5, $events);
        static::assertSame('evt-001', $events[0]->id);
        static::assertSame('evt-005', $events[4]->id);

        // 3. Verify parent-child relationships
        static::assertNull($events[0]->parentId);
        static::assertSame('evt-001', $events[1]->parentId);
        static::assertSame('evt-002', $events[2]->parentId);

        // 4. Verify findEvents with dot-notation data filter
        $filter = EventFilter::create()
            ->withData('content_type', 'article')
            ->withData('model', 'gpt-4o')
            ->build();
        $found = $store->findEvents($filter);
        static::assertCount(1, $found);
        static::assertSame('evt-003', $found[0]->id);

        // 5. Verify metrics
        $metrics = $store->metrics($filter);
        static::assertSame(1, $metrics->totalExecutions);
        static::assertSame(1500, $metrics->totalTokens);
        static::assertEqualsWithDelta(0.045, $metrics->totalCostUsd, 0.001);

        // 6. Verify runs()
        $emptyFilter = EventFilter::create()->build();
        $summaries = $store->runs($emptyFilter);
        static::assertCount(1, $summaries);
        static::assertSame('run-lifecycle', $summaries[0]->runId);
        static::assertSame(RunStatus::COMPLETED, $summaries[0]->status);
        static::assertSame('article', $summaries[0]->asBag()->get('content_type'));
        static::assertSame('seo-article', $summaries[0]->asBag()->get('chain_name'));
        static::assertNotNull($summaries[0]->completedAt);
    }

    #[DataProvider('storeProvider')]
    public function testMultipleRunsIsolation(ExecutionStoreInterface $store): void
    {
        $store->record($this->createEvent('a-1', 'run-A', ExecutionEventType::CHAIN_STARTED, '2026-05-15T10:00:00+00:00'));
        $store->record($this->createEvent('a-2', 'run-A', ExecutionEventType::CHAIN_COMPLETED, '2026-05-15T10:00:05+00:00'));
        $store->record($this->createEvent('b-1', 'run-B', ExecutionEventType::CHAIN_STARTED, '2026-05-15T11:00:00+00:00'));
        $store->record($this->createEvent('b-2', 'run-B', ExecutionEventType::CHAIN_FAILED, '2026-05-15T11:00:05+00:00'));

        static::assertCount(2, $store->findByRun('run-A'));
        static::assertCount(2, $store->findByRun('run-B'));

        $filter = EventFilter::create()->build();
        $summaries = $store->runs($filter);
        static::assertCount(2, $summaries);

        // run-B is newer
        static::assertSame('run-B', $summaries[0]->runId);
        static::assertSame(RunStatus::FAILED, $summaries[0]->status);
        static::assertSame('run-A', $summaries[1]->runId);
        static::assertSame(RunStatus::COMPLETED, $summaries[1]->status);
    }

    public function testEngineMakeCreatesStores(): void
    {
        $engine = TrackingEngine::withRegistry(TrackingRegistry::createDefault());

        $inMemory = $engine->make('memory');
        static::assertInstanceOf(TrackingBuilder::class, $inMemory);
        static::assertInstanceOf(InMemoryExecutionStore::class, $inMemory->getStore());

        $jsonStore = $engine->make('jsonfile', $this->tempDir . DIRECTORY_SEPARATOR . 'engine_json');
        static::assertInstanceOf(TrackingBuilder::class, $jsonStore);
        static::assertInstanceOf(JsonFileExecutionStore::class, $jsonStore->getStore());

        if (extension_loaded('pdo_sqlite')) {
            $sqliteStore = $engine->make('sqlite', $this->tempDir . DIRECTORY_SEPARATOR . 'engine.sqlite');
            static::assertInstanceOf(TrackingBuilder::class, $sqliteStore);
            static::assertInstanceOf(SqliteExecutionStore::class, $sqliteStore->getStore());
        }
    }

    public function testEngineThrowsOnUnknownDriver(): void
    {
        $this->expectException(InvalidDriverException::class);
        $this->expectExceptionMessage('Unknown execution store driver');

        TrackingEngine::using('redis');
    }

    public function testEngineStaticConvenienceMethods(): void
    {
        $jsonStore = TrackingEngine::using('jsonfile', $this->tempDir . DIRECTORY_SEPARATOR . 'static_json');
        static::assertInstanceOf(TrackingBuilder::class, $jsonStore);
        static::assertInstanceOf(JsonFileExecutionStore::class, $jsonStore->getStore());

        $memoryStore = TrackingEngine::using('memory');
        static::assertInstanceOf(TrackingBuilder::class, $memoryStore);
        static::assertInstanceOf(InMemoryExecutionStore::class, $memoryStore->getStore());

        $nullStore = TrackingEngine::null();
        static::assertInstanceOf(TrackingBuilder::class, $nullStore);
        static::assertInstanceOf(NullExecutionStore::class, $nullStore->getStore());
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
