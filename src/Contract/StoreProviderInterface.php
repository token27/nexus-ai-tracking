<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Contract;

/**
 * Dynamic provider for custom execution store backends.
 *
 * Register a provider via TrackingEngine::withProvider() or TrackingRegistry::addProvider()
 * to make custom backends available without modifying the library.
 *
 * Same pattern as TokenizerProviderInterface in nexus-ai-tokenizer.
 *
 * @example
 *   class RedisStoreProvider implements StoreProviderInterface
 *   {
 *       public function supports(string $driver): bool { return $driver === 'redis'; }
 *       public function create(string $driver, ?string $path = null): ExecutionStoreInterface
 *       {
 *           return new RedisExecutionStore($path ?? 'localhost:6379');
 *       }
 *   }
 *
 *   $engine = TrackingEngine::withProvider(new RedisStoreProvider());
 *   $tracker = $engine->make('redis', 'my-cluster:6379');
 */
interface StoreProviderInterface
{
    /**
     * Whether this provider can create a store for the given driver name.
     */
    public function supports(string $driver): bool;

    /**
     * Create an execution store for the given driver.
     *
     * @param string      $driver The driver name (e.g. 'redis', 'elasticsearch').
     * @param string|null $path   Optional connection string or path.
     *
     * @throws \Token27\NexusAI\Tracking\Exception\InvalidDriverException If the driver is not supported.
     */
    public function create(string $driver, ?string $path = null): ExecutionStoreInterface;
}
