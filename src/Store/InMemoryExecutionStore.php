<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Store;

use function array_filter;
use function array_slice;
use function count;
use function is_array;
use function is_float;
use function is_int;

use Token27\NexusAI\Tracking\Contract\ExecutionStoreInterface;
use Token27\NexusAI\Tracking\Core\EventFilter;
use Token27\NexusAI\Tracking\Core\ExecutionEvent;
use Token27\NexusAI\Tracking\Core\QueryMetrics;
use Token27\NexusAI\Tracking\Core\RunSummary;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;
use Token27\NexusAI\Tracking\Enum\RunStatus;

use function usort;

/**
 * In-memory execution store — zero I/O, ideal for unit tests.
 *
 * All events are stored in a plain PHP array. Data is lost when the
 * process terminates (by design). Filtering delegates to EventFilter::matchesEvent().
 */
final class InMemoryExecutionStore implements ExecutionStoreInterface
{
    /** @var ExecutionEvent[] */
    private array $events = [];

    public function record(ExecutionEvent $event): void
    {
        $this->events[] = $event;
    }

    /**
     * @return ExecutionEvent[]
     */
    public function findByRun(string $runId): array
    {
        $results = array_values(array_filter(
            $this->events,
            static fn(ExecutionEvent $e): bool => $e->runId === $runId,
        ));

        usort($results, static fn(ExecutionEvent $a, ExecutionEvent $b): int => $a->timestamp <=> $b->timestamp);

        return $results;
    }

    /**
     * @return ExecutionEvent[]
     */
    public function findEvents(EventFilter $filter, int $limit = 100, int $offset = 0): array
    {
        $matching = array_values(array_filter(
            $this->events,
            static fn(ExecutionEvent $e): bool => $filter->matchesEvent($e),
        ));

        usort($matching, static fn(ExecutionEvent $a, ExecutionEvent $b): int => $a->timestamp <=> $b->timestamp);

        return array_slice($matching, $offset, $limit);
    }

    public function metrics(EventFilter $filter): QueryMetrics
    {
        $matching = array_filter(
            $this->events,
            static fn(ExecutionEvent $e): bool => $filter->matchesEvent($e),
        );

        return QueryMetrics::fromEvents(array_values($matching));
    }

    /**
     * @return RunSummary[]
     */
    public function runs(EventFilter $filter, int $limit = 20, int $offset = 0): array
    {
        // Filter events first
        $matching = array_filter(
            $this->events,
            static fn(ExecutionEvent $e): bool => $filter->matchesEvent($e),
        );

        // Group by runId
        /** @var array<string, ExecutionEvent[]> $grouped */
        $grouped = [];
        foreach ($matching as $event) {
            $grouped[$event->runId][] = $event;
        }

        $summaries = [];
        foreach ($grouped as $runId => $runEvents) {
            $summaries[] = self::summarizeRun($runId, $runEvents);
        }

        // Sort by startedAt DESC
        usort($summaries, static fn(RunSummary $a, RunSummary $b): int => $b->startedAt <=> $a->startedAt);

        return array_slice($summaries, $offset, $limit);
    }

    // ─── Internals ────────────────────────────────────────────────────────────

    /**
     * @param ExecutionEvent[] $events All events for this run (will be sorted internally).
     */
    private static function summarizeRun(string $runId, array $events): RunSummary
    {
        usort($events, static fn(ExecutionEvent $a, ExecutionEvent $b): int => $a->timestamp <=> $b->timestamp);

        $firstEvent = $events[0];
        $lastIndex = count($events) - 1;

        // Determine run status from event types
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

        // Aggregate numeric metrics across all events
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

    /**
     * Resolve token count from event data (flat int or nested array sum).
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
