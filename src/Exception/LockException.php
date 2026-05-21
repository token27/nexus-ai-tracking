<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Exception;

use RuntimeException;

use function sprintf;

/**
 * Thrown when file-locking operations fail (JSONL backend).
 */
final class LockException extends RuntimeException
{
    public static function cannotAcquire(string $path): self
    {
        return new self(sprintf(
            'Cannot acquire exclusive lock on "%s".',
            $path,
        ));
    }

    public static function cannotOpenLockFile(string $path): self
    {
        return new self(sprintf(
            'Cannot open lock file "%s".',
            $path,
        ));
    }
}
