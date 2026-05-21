<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Enum;

/**
 * Status of a tracked execution run.
 */
enum RunStatus: string
{
    case RUNNING = 'running';
    case COMPLETED = 'completed';
    case FAILED = 'failed';
    case CANCELLED = 'cancelled';
}
