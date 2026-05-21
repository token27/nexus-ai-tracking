<?php

/**
 * Example 7: MySQL Storage Provider Integration
 *
 * This example demonstrates the structural pattern required to create a
 * MySQL Execution Store extending nexus-ai-tracking, leveraging the fluent querying
 * to produce optimized SQL dynamically.
 */

require __DIR__ . '/../vendor/autoload.php';

use Token27\NexusAI\Tracking\Contract\ExecutionStoreInterface;
use Token27\NexusAI\Tracking\Contract\StoreProviderInterface;
use Token27\NexusAI\Tracking\Core\EventFilter;
use Token27\NexusAI\Tracking\Core\ExecutionEvent;
use Token27\NexusAI\Tracking\Core\QueryMetrics;
use Token27\NexusAI\Tracking\Engine\TrackingEngine;

// ─── 1. Implement ExecutionStoreInterface for MySQL ──────────────────────────

class MySqlExecutionStore implements ExecutionStoreInterface
{
    public function __construct(private readonly PDO $pdo)
    {
        // Setup table exactly like SQLite store normally does
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS tracking_events (
                id VARCHAR(64) PRIMARY KEY,
                run_id VARCHAR(64) NOT NULL,
                parent_id VARCHAR(64),
                event_type VARCHAR(64) NOT NULL,
                event_timestamp DATETIME NOT NULL,
                data JSON NOT NULL
            )
        ");
    }

    public function record(ExecutionEvent $event): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO tracking_events (id, run_id, parent_id, event_type, event_timestamp, data)
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $event->id,
            $event->runId,
            $event->parentId,
            $event->eventType->value,
            $event->timestamp->format('Y-m-d H:i:s.u'),
            $event->asJson() // Use built-in JSON export from VO
        ]);

        // This log helps us verify the query runs in this script
        echo "Recorded event {$event->id} into MySQL simulation.\n";
    }

    public function findByRun(string $runId): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM tracking_events WHERE run_id = :runId ORDER BY event_timestamp ASC");
        $stmt->execute(['runId' => $runId]);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = $this->hydrateEvent($row);
        }
        return $results;
    }

    public function findEvents(EventFilter $filter, int $limit = 100, int $offset = 0): array
    {
        // 1. Build WHERE clauses dynamically
        [$where, $params] = $this->buildWhereClause($filter);

        $sql = "SELECT * FROM tracking_events WHERE {$where} ORDER BY event_timestamp DESC LIMIT " . (int) $limit . " OFFSET " . (int) $offset;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = $this->hydrateEvent($row);
        }
        return $results;
    }

    public function metrics(EventFilter $filter): QueryMetrics
    {
        [$where, $params] = $this->buildWhereClause($filter);

        // Use native MySQL json_extract functions to perform aggregations rapidly over millions of rows
        $sql = "
            SELECT 
                COUNT(id) as total_execs,
                COALESCE(SUM(JSON_EXTRACT(data, '$.tokens')), 0) as total_tokens,
                COALESCE(SUM(JSON_EXTRACT(data, '$.cost_usd')), 0) as total_cost,
                COALESCE(AVG(JSON_EXTRACT(data, '$.latency_ms')), 0) as avg_latency
            FROM tracking_events
            WHERE {$where}
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return new QueryMetrics(
            totalExecutions: (int) ($row['total_execs'] ?? 0),
            totalCostUsd: (float) ($row['total_cost'] ?? 0),
            totalTokens: (int) ($row['total_tokens'] ?? 0),
            avgLatencyMs: (float) ($row['avg_latency'] ?? 0),
        );
    }

    public function runs(EventFilter $filter, int $limit = 20, int $offset = 0): array
    {
        // Same concept, natively grouping by run_id natively in SQL.
        return [];
    }

    /** Helper function to build dynamic WHERE clauses and extract JSON properties */
    private function buildWhereClause(EventFilter $filter): array
    {
        $conditions = ["1=1"];
        $params = [];

        if ($filter->getEventType() !== null) {
            $conditions[] = "event_type = ?";
            $params[] = $filter->getEventType()->value;
        }

        foreach ($filter->getDataFilters() as $idx => $dataFilter) {
            // Transform dot-notation to MySQL JSON paths ('model' -> '$.model')
            $jsonPath = '$.' . $dataFilter['path'];
            // Using standard json_extract natively compatible with SQLite mockup as well as MySQL natively
            $conditions[] = "json_extract(data, '{$jsonPath}') = ?";
            $params[] = $dataFilter['value'];
        }

        return [implode(' AND ', $conditions), $params];
    }

    private function hydrateEvent(array $row): ExecutionEvent
    {
        return new ExecutionEvent(
            id: $row['id'],
            runId: $row['run_id'],
            parentId: $row['parent_id'],
            eventType: \Token27\NexusAI\Tracking\Enum\ExecutionEventType::from($row['event_type']),
            timestamp: new DateTimeImmutable($row['event_timestamp']),
            data: json_decode($row['data'], true, 512, JSON_THROW_ON_ERROR),
        );
    }
}

// ─── 2. Implement StoreProviderInterface ──────────────────────────────────────

class MySqlStoreProvider implements StoreProviderInterface
{
    public function supports(string $driver): bool
    {
        return $driver === 'mysql';
    }

    public function create(string $driver, ?string $path = null): ExecutionStoreInterface
    {
        // For testing we will just proxy a SQLite in-memory instance 
        // to show behavior without needing a real MySQL container.
        // In real life: new PDO('mysql:host=...;dbname=...', 'user', 'pass')
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        return new MySqlExecutionStore($pdo);
    }
}

// ─── 3. Usage inside application ──────────────────────────────────────────────

$engine = TrackingEngine::withProvider(new MySqlStoreProvider());
$tracker = $engine->make('mysql', 'mysql:host=localhost;dbname=nexus');

// Because of the Fluent API architecture, TrackingBuilder->record returns itself ($tracker)!
// We can now cascade operations sequentially with full autocomplete
$tracker
    // 1. Record start execution
    ->track(\Token27\NexusAI\Tracking\Enum\ExecutionEventType::CHAIN_STARTED, 'run-mysql-01')
    ->with('chain_name', 'mysql-content-gen')
    ->record()

    // 2. Record API step
    ->track(\Token27\NexusAI\Tracking\Enum\ExecutionEventType::STEP_COMPLETED, 'run-mysql-01')
    ->withModel('gpt-4o')
    ->withCostUsd(0.15)
    ->withTokens(3000)
    ->withLatencyMs(2000)
    ->with('prompt', ['version' => 'mysql-v1', 'source' => 'db'])
    ->record()

    // 3. Record close execution
    ->track(\Token27\NexusAI\Tracking\Enum\ExecutionEventType::CHAIN_COMPLETED, 'run-mysql-01')
    ->with('total_cost', 0.15)
    ->record();

echo "\nMySQL Events dynamically logged. Now simulating JSON aggregations...\n";

// Fluent querying using withData
$metrics = $tracker->query()
    ->withData('model', 'gpt-4o')
    ->withData('prompt.version', 'mysql-v1') // Filter via dynamic mysql JSON path
    ->metrics();

echo "\n--- Metrics via JSON_EXTRACT ---";
echo "\nTotal Cost: \${$metrics->totalCostUsd}";
echo "\nTotal Executions: {$metrics->totalExecutions}";
echo "\nAvg Latency: {$metrics->avgLatencyMs} ms\n";
