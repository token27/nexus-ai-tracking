<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Catalog;

use Closure;

use function sys_get_temp_dir;

use Token27\NexusAI\Tracking\Contract\ExecutionStoreInterface;
use Token27\NexusAI\Tracking\Store\InMemoryExecutionStore;
use Token27\NexusAI\Tracking\Store\JsonFileExecutionStore;
use Token27\NexusAI\Tracking\Store\NullExecutionStore;
use Token27\NexusAI\Tracking\Store\SqliteExecutionStore;

/**
 * Default driver→factory mappings for the auto-configured tracking registry.
 *
 * Each entry maps a driver name to a factory closure that creates the corresponding
 * ExecutionStoreInterface implementation. Factories receive an optional path argument.
 *
 * Same pattern as ModelCatalog in nexus-ai-tokenizer and DefaultPriceCatalog in nexus-ai-pricing.
 *
 * EXTENDING THE CATALOG:
 *   Use TrackingEngine::withProvider() or TrackingRegistry::addProvider()
 *   to register custom backends without modifying this file.
 *
 * @example
 *   $factories = DefaultStoreCatalog::getDefaultFactories();
 *   $store = ($factories['jsonfile'])('/var/tracking');
 */
final class DefaultStoreCatalog
{
    /**
     * Return driver name → factory pairs.
     *
     * Factories are closures so optional dependencies (PDO, etc.) are only
     * loaded when a matching driver is actually requested.
     *
     * @return array<string, Closure(string|null): ExecutionStoreInterface>
     */
    public static function getDefaultFactories(): array
    {
        return [
            'jsonfile' => static fn(?string $path): ExecutionStoreInterface => new JsonFileExecutionStore(
                $path ?? sys_get_temp_dir() . '/nexus-ai-tracking',
            ),
            'json' => static fn(?string $path): ExecutionStoreInterface => new JsonFileExecutionStore(
                $path ?? sys_get_temp_dir() . '/nexus-ai-tracking',
            ),
            'sqlite' => static fn(?string $path): ExecutionStoreInterface => SqliteExecutionStore::fromPath(
                $path ?? sys_get_temp_dir() . '/nexus-ai-tracking.sqlite',
            ),
            'memory' => static fn(?string $path): ExecutionStoreInterface => new InMemoryExecutionStore(),
            'inmemory' => static fn(?string $path): ExecutionStoreInterface => new InMemoryExecutionStore(),
            'null' => static fn(?string $path): ExecutionStoreInterface => new NullExecutionStore(),
        ];
    }

    /**
     * Get all registered driver names.
     *
     * @return list<string>
     */
    public static function getKnownDrivers(): array
    {
        return array_keys(self::getDefaultFactories());
    }
}
