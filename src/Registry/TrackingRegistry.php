<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Registry;

use Closure;
use Token27\NexusAI\Tracking\Catalog\DefaultStoreCatalog;
use Token27\NexusAI\Tracking\Contract\ExecutionStoreInterface;
use Token27\NexusAI\Tracking\Contract\StoreProviderInterface;
use Token27\NexusAI\Tracking\Exception\InvalidDriverException;

/**
 * Registry for execution store backends with lazy-loading factories and dynamic providers.
 *
 * Resolution order (highest to lowest priority):
 *   1. Resolved cache (previously created stores)
 *   2. Registered factories (eager or lazy)
 *   3. Dynamic providers (StoreProviderInterface chain)
 *   4. InvalidDriverException
 *
 * Modeled after PricingRegistry and TokenizerRegistry for ecosystem consistency.
 *
 * @example
 *   // Use the default catalog (jsonfile, sqlite, memory, null)
 *   $registry = TrackingRegistry::createDefault();
 *   $store = $registry->resolve('sqlite', '/var/data/tracking.sqlite');
 *
 *   // Register a custom backend
 *   $registry->register('redis', fn(?string $path) => new RedisStore($path ?? 'localhost'));
 *   $store = $registry->resolve('redis', 'my-cluster:6379');
 *
 *   // Dynamic provider (checked at resolve time)
 *   $registry->addProvider(new ElasticsearchStoreProvider());
 */
final class TrackingRegistry
{
    /**
     * @var array<string, Closure(string|null): ExecutionStoreInterface>
     */
    private array $factories = [];

    /**
     * @var list<StoreProviderInterface>
     */
    private array $providers = [];

    /**
     * @var array<string, ExecutionStoreInterface> driver+path → resolved store cache
     */
    private array $resolved = [];

    public function __construct() {}

    /**
     * Create a registry pre-populated with all DefaultStoreCatalog entries.
     */
    public static function createDefault(): self
    {
        $registry = new self();

        foreach (DefaultStoreCatalog::getDefaultFactories() as $driver => $factory) {
            $registry->factories[$driver] = $factory;
        }

        return $registry;
    }

    /**
     * Register a factory for a driver name (eager — stored immediately).
     *
     * Later registrations override earlier ones for the same driver.
     *
     * @param string                                                     $driver  Driver name (e.g. 'redis', 'dynamodb').
     * @param Closure(string|null): ExecutionStoreInterface $factory Factory creating the store.
     */
    public function register(string $driver, Closure $factory): self
    {
        $this->factories[$driver] = $factory;

        // Invalidate cache for this driver (in case it was previously resolved)
        foreach (array_keys($this->resolved) as $key) {
            if (str_starts_with($key, $driver . ':')) {
                unset($this->resolved[$key]);
            }
        }

        return $this;
    }

    /**
     * Add a dynamic provider to the resolution chain.
     *
     * Providers are checked after factories. The first provider that supports()
     * the requested driver wins.
     */
    public function addProvider(StoreProviderInterface $provider): self
    {
        $this->providers[] = $provider;

        return $this;
    }

    /**
     * Resolve a store for the given driver and optional path.
     *
     * Results are cached: subsequent calls with the same driver+path return the same instance.
     *
     * @param string      $driver Driver name.
     * @param string|null $path   Optional path/connection string.
     *
     * @throws InvalidDriverException If no factory or provider can handle the driver.
     */
    public function resolve(string $driver, ?string $path = null): ExecutionStoreInterface
    {
        $cacheKey = $driver . ':' . ($path ?? '__null__');

        // 1. Cached resolution
        if (isset($this->resolved[$cacheKey])) {
            return $this->resolved[$cacheKey];
        }

        // 2. Factory match
        if (isset($this->factories[$driver])) {
            $store = ($this->factories[$driver])($path);
            $this->resolved[$cacheKey] = $store;

            return $store;
        }

        // 3. Provider chain
        foreach ($this->providers as $provider) {
            if ($provider->supports($driver)) {
                $store = $provider->create($driver, $path);
                $this->resolved[$cacheKey] = $store;

                return $store;
            }
        }

        // 4. Unknown driver
        throw InvalidDriverException::unknownDriver($driver, $this->getKnownDrivers());
    }

    /**
     * Check if a driver is available (via factory or provider).
     */
    public function hasDriver(string $driver): bool
    {
        if (isset($this->factories[$driver])) {
            return true;
        }

        foreach ($this->providers as $provider) {
            if ($provider->supports($driver)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get all driver names with registered factories (does not include dynamic providers).
     *
     * @return list<string>
     */
    public function getKnownDrivers(): array
    {
        return array_keys($this->factories);
    }
}
