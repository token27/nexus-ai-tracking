<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Enum;

/**
 * Types of execution events tracked across the ecosystem.
 *
 * Values use dot-notation for hierarchical readability in JSONL output.
 */
enum ExecutionEventType: string
{
    case CHAIN_STARTED = 'chain.started';
    case CHAIN_COMPLETED = 'chain.completed';
    case CHAIN_FAILED = 'chain.failed';

    case STEP_STARTED = 'step.started';
    case STEP_COMPLETED = 'step.completed';
    case STEP_FAILED = 'step.failed';

    case PROMPT_EXECUTED = 'prompt.executed';

    case TRANSFORM_STARTED = 'transform.started';
    case TRANSFORM_COMPLETED = 'transform.completed';
    case TRANSFORM_FAILED = 'transform.failed';

    case CONTENT_GENERATED = 'content.generated';
}
