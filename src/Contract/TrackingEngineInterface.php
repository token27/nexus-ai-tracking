<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Contract;

use Token27\NexusAI\Tracking\Builder\TrackingBuilder;

/**
 * Entry point contract for the execution tracking engine.
 *
 * Implementations provide static factory methods for zero-config usage
 * and instance methods for dependency-injection scenarios.
 *
 * Static entry points (zero-config):
 *   TrackingEngine::using('jsonfile', '/var/tracking')
 *   TrackingEngine::using('sqlite', '/var/tracking.sqlite')
 *   TrackingEngine::using('memory')
 *   TrackingEngine::withStore($customStore)
 *   TrackingEngine::null()
 *
 * Instance entry point (DI):
 *   $engine = new TrackingEngine(registry: $registry);
 *   $tracker = $engine->make('sqlite', '/path');
 */
interface TrackingEngineInterface
{
    /**
     * Create a builder using a named driver from the registry.
     *
     * @param string      $driver Driver name (e.g. 'jsonfile', 'sqlite', 'memory', 'null').
     * @param string|null $path   Filesystem path for file-backed drivers. Ignored by in-memory/null drivers.
     */
    public function make(string $driver, ?string $path = null): TrackingBuilder;

    /**
     * Get all driver names known to the registry.
     *
     * @return list<string>
     */
    public function getKnownDrivers(): array;

    /**
     * Check whether a specific driver name is registered.
     */
    public function hasDriver(string $driver): bool;
}
