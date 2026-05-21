<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Core;

use DateTimeImmutable;
use Token27\NexusAI\Tracking\Enum\RunStatus;

/**
 * Immutable summary of an execution run.
 *
 * Produced by the runs() query terminal — a lightweight projection
 * over events belonging to a single runId.
 *
 * The $data field carries dynamic key-value pairs extracted from the
 * first event of the run, accessible via asBag() for OO navigation.
 *
 * @example
 *   foreach ($tracker->query()->runs() as $run) {
 *       echo $run->runId;
 *       echo $run->status->value;
 *       echo $run->asBag()->get('content_type');
 *       echo $run->asBag()->get('chain_name');
 *   }
 */
final readonly class RunSummary
{
    /**
     * @param string               $runId        Unique run identifier.
     * @param RunStatus            $status       Derived from last event type.
     * @param DateTimeImmutable    $startedAt    Timestamp of the first event.
     * @param DateTimeImmutable|null $completedAt Timestamp of the completion event (if any).
     * @param float                $totalCostUsd Summed cost_usd across all events.
     * @param int                  $totalTokens  Summed tokens across all events (flat or nested).
     * @param int                  $totalLatencyMs Summed latency_ms across all events.
     * @param int                  $stepCount    Number of step/prompt events.
     * @param array<string, mixed> $data         Dynamic data from the first event of the run.
     */
    public function __construct(
        public string $runId,
        public RunStatus $status,
        public DateTimeImmutable $startedAt,
        public ?DateTimeImmutable $completedAt,
        public float $totalCostUsd,
        public int $totalTokens,
        public int $totalLatencyMs,
        public int $stepCount,
        public array $data = [],
    ) {}

    /**
     * Wrap the run's dynamic data in a DynamicBag for fluent OO navigation.
     *
     * @example
     *   $run->asBag()->get('content_type');   // 'seo-article'
     *   $run->asBag()->get('chain_name');      // 'seo-pipeline'
     */
    public function asBag(): DynamicBag
    {
        return DynamicBag::from($this->data);
    }
}
