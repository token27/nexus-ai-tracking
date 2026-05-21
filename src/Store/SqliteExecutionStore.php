<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Store;

use function array_map;

use DateTimeImmutable;
use DateTimeInterface;

use function dirname;
use function implode;
use function is_array;
use function is_dir;
use function is_float;
use function is_int;

use PDO;
use PDOException;
use Token27\NexusAI\Tracking\Contract\ExecutionStoreInterface;
use Token27\NexusAI\Tracking\Core\EventFilter;
use Token27\NexusAI\Tracking\Core\ExecutionEvent;
use Token27\NexusAI\Tracking\Core\QueryMetrics;
use Token27\NexusAI\Tracking\Core\RunSummary;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;
use Token27\NexusAI\Tracking\Enum\RunStatus;
use Token27\NexusAI\Tracking\Exception\StorageException;

/**
 * SQLite-backed execution store with auto-schema creation and dynamic json_extract filtering.
 *
 * Data filters from EventFilter are translated to json_extract(data, '$.path') WHERE clauses,
 * supporting dot-notation for arbitrary nested data queries natively in SQL.
 *
 * Thread-safe via SQLite's built-in locking + transactions.
 */
final class SqliteExecutionStore implements ExecutionStoreInterface
{
    private readonly PDO $pdo;

    private bool $schemaEnsured = false;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->ensureSchema();
    }

    /**
     * Create from a file path (auto-creates directory + database).
     */
    public static function fromPath(string $dbPath): self
    {
        $dir = dirname($dbPath);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw StorageException::directoryCreationFailed($dir);
        }

        return new self(new PDO('sqlite:' . $dbPath));
    }

    // ─── Write ────────────────────────────────────────────────────────────────

    public function record(ExecutionEvent $event): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO executions (id, run_id, parent_id, event_type, timestamp, data)
             VALUES (:id, :run_id, :parent_id, :event_type, :timestamp, :data)',
        );

        $stmt->execute([
            ':id' => $event->id,
            ':run_id' => $event->runId,
            ':parent_id' => $event->parentId,
            ':event_type' => $event->eventType->value,
            ':timestamp' => $event->timestamp->format(DateTimeInterface::ATOM),
            ':data' => json_encode($event->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ]);
    }

    // ─── Read ─────────────────────────────────────────────────────────────────

    /** @return ExecutionEvent[] */
    public function findByRun(string $runId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, run_id, parent_id, event_type, timestamp, data
             FROM executions
             WHERE run_id = :run_id
             ORDER BY timestamp ASC',
        );
        $stmt->execute([':run_id' => $runId]);

        return array_map(
            static fn(array $row): ExecutionEvent => self::hydrateEvent($row),
            $stmt->fetchAll(PDO::FETCH_ASSOC),
        );
    }

    /** @return ExecutionEvent[] */
    public function findEvents(EventFilter $filter, int $limit = 100, int $offset = 0): array
    {
        [$where, $params] = $this->buildWhereClause($filter);

        $sql = 'SELECT id, run_id, parent_id, event_type, timestamp, data FROM executions'
            . $where . ' ORDER BY timestamp ASC LIMIT :limit OFFSET :offset';

        $stmt = $this->pdo->prepare($sql);

        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return array_map(
            static fn(array $row): ExecutionEvent => self::hydrateEvent($row),
            $stmt->fetchAll(PDO::FETCH_ASSOC),
        );
    }

    public function metrics(EventFilter $filter): QueryMetrics
    {
        // Use findEvents without limit to get all matching, then compute
        $events = $this->findEvents($filter, limit: PHP_INT_MAX);

        return QueryMetrics::fromEvents($events);
    }

    /** @return RunSummary[] */
    public function runs(EventFilter $filter, int $limit = 20, int $offset = 0): array
    {
        [$where, $params] = $this->buildWhereClause($filter);

        // Get paginated distinct run IDs from matching events
        $sql = 'SELECT run_id, MIN(timestamp) AS first_ts FROM executions'
            . $where . ' GROUP BY run_id ORDER BY first_ts DESC LIMIT :limit OFFSET :offset';

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $runRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $summaries = [];
        foreach ($runRows as $runRow) {
            $runId = $runRow['run_id'];
            $events = $this->findByRun($runId);
            if ($events !== []) {
                $summaries[] = self::summarizeRun($runId, $events);
            }
        }

        return $summaries;
    }

    // ─── Dynamic WHERE builder ────────────────────────────────────────────────

    /**
     * Build WHERE clause from EventFilter with dynamic json_extract for data filters.
     *
     * Dot-notation paths are translated to SQLite json_extract():
     *   'model'          → json_extract(data, '$.model')
     *   'prompt.source'  → json_extract(data, '$.prompt.source')
     *   'tokens.prompt'  → json_extract(data, '$.tokens.prompt')
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildWhereClause(EventFilter $filter): array
    {
        $conditions = [];
        $params = [];

        // Envelope conditions
        $eventType = $filter->getEventType();
        if ($eventType !== null) {
            $conditions[] = 'event_type = :event_type';
            $params[':event_type'] = $eventType->value;
        }

        $dateFrom = $filter->getDateFrom();
        if ($dateFrom !== null) {
            $conditions[] = 'timestamp >= :date_from';
            $params[':date_from'] = $dateFrom->format(DateTimeInterface::ATOM);
        }

        $dateTo = $filter->getDateTo();
        if ($dateTo !== null) {
            $conditions[] = 'timestamp <= :date_to';
            $params[':date_to'] = $dateTo->format(DateTimeInterface::ATOM);
        }

        // Dynamic data filters → json_extract
        foreach ($filter->getDataFilters() as $i => $df) {
            $path = $df['path'];
            $paramKey = ':df_' . $i;

            $conditions[] = "json_extract(data, '\$." . $path . "') = " . $paramKey;
            $params[$paramKey] = $df['value'];
        }

        $whereClause = $conditions !== []
            ? ' WHERE ' . implode(' AND ', $conditions)
            : '';

        return [$whereClause, $params];
    }

    // ─── Schema ───────────────────────────────────────────────────────────────

    private function ensureSchema(): void
    {
        if ($this->schemaEnsured) {
            return;
        }

        try {
            $this->pdo->exec('
                CREATE TABLE IF NOT EXISTS executions (
                    id TEXT PRIMARY KEY,
                    run_id TEXT NOT NULL,
                    parent_id TEXT,
                    event_type TEXT NOT NULL,
                    timestamp TEXT NOT NULL,
                    data TEXT NOT NULL
                )
            ');
            $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_executions_run_id ON executions(run_id)');
            $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_executions_event_type ON executions(event_type)');
            $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_executions_timestamp ON executions(timestamp)');
        } catch (PDOException $e) {
            throw StorageException::schemaCreationFailed($e->getMessage());
        }

        $this->schemaEnsured = true;
    }

    // ─── Hydration ────────────────────────────────────────────────────────────

    /** @param array<string, string|null> $row */
    private static function hydrateEvent(array $row): ExecutionEvent
    {
        /** @var array<string, mixed> $data */
        $data = json_decode((string) ($row['data'] ?? '{}'), true, 512, JSON_THROW_ON_ERROR);

        return new ExecutionEvent(
            id: (string) ($row['id'] ?? ''),
            runId: (string) ($row['run_id'] ?? ''),
            parentId: $row['parent_id'] ?? null,
            eventType: ExecutionEventType::from((string) ($row['event_type'] ?? '')),
            timestamp: new DateTimeImmutable((string) ($row['timestamp'] ?? 'now')),
            data: $data,
        );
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
