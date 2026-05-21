<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Store;

use function array_slice;

use DateTimeImmutable;

use function dirname;
use function explode;
use function is_array;
use function is_dir;
use function is_file;
use function is_float;
use function is_int;
use function is_resource;
use function sort;
use function str_ends_with;
use function strlen;

use Token27\NexusAI\Tracking\Contract\ExecutionStoreInterface;
use Token27\NexusAI\Tracking\Core\EventFilter;
use Token27\NexusAI\Tracking\Core\ExecutionEvent;
use Token27\NexusAI\Tracking\Core\QueryMetrics;
use Token27\NexusAI\Tracking\Core\RunSummary;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;
use Token27\NexusAI\Tracking\Enum\RunStatus;
use Token27\NexusAI\Tracking\Exception\LockException;
use Token27\NexusAI\Tracking\Exception\StorageException;

use function usort;

/**
 * JSONL-based execution store with daily file partitioning and file locking.
 *
 * Storage layout:
 *   {storagePath}/YYYY-MM/executions-YYYY-MM-DD.jsonl
 *
 * Thread-safety: each write acquires an exclusive flock() on a sibling .lock
 * file to serialize concurrent appends.
 *
 * Filtering delegates entirely to EventFilter::matchesEvent() — no query language
 * needed. For large datasets prefer the SQLite store.
 */
final class JsonFileExecutionStore implements ExecutionStoreInterface
{
    private readonly string $storagePath;

    public function __construct(string $storagePath)
    {
        $this->storagePath = rtrim($storagePath, '/\\') . DIRECTORY_SEPARATOR;
        $this->ensureDirectory($this->storagePath);
    }

    // ─── Write ────────────────────────────────────────────────────────────────

    public function record(ExecutionEvent $event): void
    {
        $filePath = $this->getFilePath($event->timestamp);
        $this->ensureDirectory(dirname($filePath));

        $jsonLine = json_encode(
            $event->toArray(),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );

        $this->writeWithLock($filePath, $jsonLine . "\n");
    }

    // ─── Read ─────────────────────────────────────────────────────────────────

    /** @return ExecutionEvent[] */
    public function findByRun(string $runId): array
    {
        $events = [];

        foreach ($this->iterateAllFiles() as $filePath) {
            foreach ($this->readLines($filePath) as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }

                /** @var array<string, mixed> $decoded */
                $decoded = json_decode($line, true, 512, JSON_THROW_ON_ERROR);

                if (($decoded['run_id'] ?? '') === $runId) {
                    $events[] = ExecutionEvent::fromArray($decoded);
                }
            }
        }

        usort($events, static fn(ExecutionEvent $a, ExecutionEvent $b): int => $a->timestamp <=> $b->timestamp);

        return $events;
    }

    /** @return ExecutionEvent[] */
    public function findEvents(EventFilter $filter, int $limit = 100, int $offset = 0): array
    {
        $matching = [];

        foreach ($this->iterateAllFiles() as $filePath) {
            if (!$this->fileMatchesDateRange($filePath, $filter)) {
                continue;
            }

            foreach ($this->readLines($filePath) as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }

                /** @var array<string, mixed> $decoded */
                $decoded = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                $event = ExecutionEvent::fromArray($decoded);

                if ($filter->matchesEvent($event)) {
                    $matching[] = $event;
                }
            }
        }

        usort($matching, static fn(ExecutionEvent $a, ExecutionEvent $b): int => $a->timestamp <=> $b->timestamp);

        return array_slice($matching, $offset, $limit);
    }

    public function metrics(EventFilter $filter): QueryMetrics
    {
        $events = $this->findEvents($filter, limit: PHP_INT_MAX);

        return QueryMetrics::fromEvents($events);
    }

    /** @return RunSummary[] */
    public function runs(EventFilter $filter, int $limit = 20, int $offset = 0): array
    {
        /** @var array<string, ExecutionEvent[]> $grouped */
        $grouped = [];

        foreach ($this->iterateAllFiles() as $filePath) {
            if (!$this->fileMatchesDateRange($filePath, $filter)) {
                continue;
            }

            foreach ($this->readLines($filePath) as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }

                /** @var array<string, mixed> $decoded */
                $decoded = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                $event = ExecutionEvent::fromArray($decoded);

                if ($filter->matchesEvent($event)) {
                    $grouped[$event->runId][] = $event;
                }
            }
        }

        $summaries = [];
        foreach ($grouped as $runId => $runEvents) {
            $summaries[] = self::summarizeRun($runId, $runEvents);
        }

        usort($summaries, static fn(RunSummary $a, RunSummary $b): int => $b->startedAt <=> $a->startedAt);

        return array_slice($summaries, $offset, $limit);
    }

    // ─── Internals ────────────────────────────────────────────────────────────

    private function getFilePath(DateTimeImmutable $date): string
    {
        $monthDir = $date->format('Y-m');
        $dayFile = 'executions-' . $date->format('Y-m-d') . '.jsonl';

        return $this->storagePath . $monthDir . DIRECTORY_SEPARATOR . $dayFile;
    }

    private function writeWithLock(string $filePath, string $content): void
    {
        $lockPath = $filePath . '.lock';
        $lockHandle = @fopen($lockPath, 'c+');

        if ($lockHandle === false) {
            throw LockException::cannotOpenLockFile($lockPath);
        }

        try {
            if (!flock($lockHandle, LOCK_EX)) {
                throw LockException::cannotAcquire($lockPath);
            }

            $fh = @fopen($filePath, 'ab');
            if ($fh === false) {
                throw StorageException::writeFailure($filePath, 'Cannot open file for append.');
            }

            try {
                $bytes = fwrite($fh, $content);
                if ($bytes === false || $bytes !== strlen($content)) {
                    throw StorageException::writeFailure($filePath, 'Short write.');
                }
            } finally {
                fclose($fh);
            }
        } finally {
            if (is_resource($lockHandle)) {
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
            }
        }
    }

    /** @return string[] */
    private function readLines(string $filePath): array
    {
        if (!is_file($filePath)) {
            return [];
        }

        $content = @file_get_contents($filePath);
        if ($content === false) {
            throw StorageException::readFailure($filePath, 'Cannot read file.');
        }

        return explode("\n", $content);
    }

    /** @return string[] Sorted chronologically by filename. */
    private function iterateAllFiles(): array
    {
        if (!is_dir($this->storagePath)) {
            return [];
        }

        $files = [];
        $monthDirs = @scandir($this->storagePath);
        if ($monthDirs === false) {
            return [];
        }

        foreach ($monthDirs as $monthDir) {
            if ($monthDir === '.' || $monthDir === '..') {
                continue;
            }

            $monthPath = $this->storagePath . $monthDir;
            if (!is_dir($monthPath)) {
                continue;
            }

            $dayFiles = @scandir($monthPath);
            if ($dayFiles === false) {
                continue;
            }

            foreach ($dayFiles as $dayFile) {
                if (!str_ends_with($dayFile, '.jsonl')) {
                    continue;
                }

                $files[] = $monthPath . DIRECTORY_SEPARATOR . $dayFile;
            }
        }

        sort($files);

        return $files;
    }

    /**
     * Skip files whose date is outside the filter's date range (optimisation).
     * Uses the filename pattern `executions-YYYY-MM-DD.jsonl`.
     */
    private function fileMatchesDateRange(string $filePath, EventFilter $filter): bool
    {
        $dateFrom = $filter->getDateFrom();
        $dateTo = $filter->getDateTo();

        if ($dateFrom === null && $dateTo === null) {
            return true;
        }

        $basename = basename($filePath);

        if (preg_match('/executions-(\d{4}-\d{2}-\d{2})\.jsonl/', $basename, $matches) !== 1) {
            return true;
        }

        $fileDate = new DateTimeImmutable($matches[1]);

        if ($dateFrom !== null) {
            $fromDay = new DateTimeImmutable($dateFrom->format('Y-m-d'));
            if ($fileDate < $fromDay) {
                return false;
            }
        }

        if ($dateTo !== null) {
            $toDay = new DateTimeImmutable($dateTo->format('Y-m-d'));
            if ($fileDate > $toDay) {
                return false;
            }
        }

        return true;
    }

    private function ensureDirectory(string $path): void
    {
        if (is_dir($path)) {
            return;
        }

        if (!@mkdir($path, 0755, true) && !is_dir($path)) {
            throw StorageException::directoryCreationFailed($path);
        }
    }

    /** @param ExecutionEvent[] $events */
    private static function summarizeRun(string $runId, array $events): RunSummary
    {
        usort($events, static fn(ExecutionEvent $a, ExecutionEvent $b): int => $a->timestamp <=> $b->timestamp);

        $firstEvent = $events[0];
        $status = RunStatus::RUNNING;
        $completedAt = null;

        foreach ($events as $event) {
            if (
                $event->eventType === ExecutionEventType::CHAIN_COMPLETED
                || $event->eventType === ExecutionEventType::CONTENT_GENERATED
            ) {
                $status = RunStatus::COMPLETED;
                $completedAt = $event->timestamp;
            } elseif ($event->eventType === ExecutionEventType::CHAIN_FAILED) {
                $status = RunStatus::FAILED;
                $completedAt = $event->timestamp;
            }
        }

        $totalCost = 0.0;
        $totalTokens = 0;
        $totalLatency = 0;
        $stepCount = 0;

        foreach ($events as $event) {
            $totalCost += (float) ($event->data['cost_usd'] ?? 0.0);
            $totalLatency += (int) ($event->data['latency_ms'] ?? 0);
            $totalTokens += self::resolveTokens($event->data);

            if (
                $event->eventType === ExecutionEventType::STEP_COMPLETED
                || $event->eventType === ExecutionEventType::PROMPT_EXECUTED
            ) {
                $stepCount++;
            }
        }

        return new RunSummary(
            runId: $runId,
            status: $status,
            startedAt: $firstEvent->timestamp,
            completedAt: $completedAt,
            totalCostUsd: $totalCost,
            totalTokens: $totalTokens,
            totalLatencyMs: $totalLatency,
            stepCount: $stepCount,
            data: $firstEvent->data,
        );
    }

    /** @param array<string, mixed> $data */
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
