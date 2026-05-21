<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Exception;

use RuntimeException;

use function sprintf;

/**
 * Thrown when a storage backend encounters an I/O or persistence error.
 */
final class StorageException extends RuntimeException
{
    public static function writeFailure(string $path, string $reason): self
    {
        return new self(sprintf(
            'Failed to write to storage at "%s": %s',
            $path,
            $reason,
        ));
    }

    public static function readFailure(string $path, string $reason): self
    {
        return new self(sprintf(
            'Failed to read from storage at "%s": %s',
            $path,
            $reason,
        ));
    }

    public static function directoryCreationFailed(string $path): self
    {
        return new self(sprintf(
            'Failed to create storage directory "%s".',
            $path,
        ));
    }

    public static function schemaCreationFailed(string $reason): self
    {
        return new self(sprintf(
            'Failed to create database schema: %s',
            $reason,
        ));
    }
}
