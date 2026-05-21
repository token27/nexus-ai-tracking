<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Exception;

use function implode;

use InvalidArgumentException;

use function sprintf;

/**
 * Thrown when an unknown or unsupported store driver is requested.
 *
 * Replaces the generic InvalidArgumentException from the old ExecutionStoreFactory.
 */
final class InvalidDriverException extends InvalidArgumentException
{
    /**
     * @param string       $driver       The requested driver name.
     * @param list<string> $knownDrivers The list of known/supported driver names.
     */
    public static function unknownDriver(string $driver, array $knownDrivers = []): self
    {
        $message = sprintf('Unknown execution store driver "%s".', $driver);

        if ($knownDrivers !== []) {
            $message .= sprintf(' Supported drivers: %s.', implode(', ', $knownDrivers));
        }

        return new self($message);
    }
}
