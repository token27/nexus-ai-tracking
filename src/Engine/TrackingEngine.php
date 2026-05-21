<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Engine;

use Token27\NexusAI\Tracking\Builder\TrackingBuilder;
use Token27\NexusAI\Tracking\Catalog\DefaultStoreCatalog;
use Token27\NexusAI\Tracking\Contract\ExecutionStoreInterface;
use Token27\NexusAI\Tracking\Contract\StoreProviderInterface;
use Token27\NexusAI\Tracking\Contract\TrackingEngineInterface;
use Token27\NexusAI\Tracking\Registry\TrackingRegistry;
use Token27\NexusAI\Tracking\Store\NullExecutionStore;

/**
 * Main entry point for execution tracking.
 *
 * Static methods provide zero-config access using the default registry.
 * Instance methods allow building up custom configurations.
 *
 * Follows the same pattern as PricingEngine and TokenizerEngine.
 *
 * ─── ZERO-CONFIG (JSONL) ────────────────────────────────────────────────────
 *
 *   $tracker = TrackingEngine::using('jsonfile', '/var/tracking');
 *   $tracker->track(ExecutionEventType::STEP_COMPLETED, $runId)->with('model', 'gpt-4o')->record();
 *   $runs = $tracker->query()->runs();
 *
 * ─── SQLITE ─────────────────────────────────────────────────────────────────
 *
 *   $tracker = TrackingEngine::using('sqlite', '/var/tracking.sqlite');
 *   $events  = $tracker->query()->withData('model', 'gpt-4o')->search();
 *
 * ─── IN-MEMORY (tests) ─────────────────────────────────────────────────────
 *
 *   $tracker = TrackingEngine::using('memory');
 *
 * ─── NO-OP (tracking disabled) ─────────────────────────────────────────────
 *
 *   $tracker = TrackingEngine::null();
 *
 * ─── CUSTOM STORE (DI) ─────────────────────────────────────────────────────
 *
 *   $tracker = TrackingEngine::withStore(new RedisExecutionStore($redis));
 *
 * ─── CUSTOM PROVIDER (extensibility) ───────────────────────────────────────
 *
 *   $engine = TrackingEngine::withProvider(new MyCloudStoreProvider());
 *   $tracker = $engine->make('cloud-store', 'my-bucket');
 *
 * ─── DEPENDENCY INJECTION (recommended for production) ─────────────────────
 *
 *   $engine = new TrackingEngine(registry: $customRegistry);
 *   $tracker = $engine->make('sqlite', '/path');
 *
 * ─── INTEGRATION WITH nexus-ai-content ─────────────────────────────────────
 *
 *   // Get the store for WorkflowContext injection:
 *   $store = TrackingEngine::using('sqlite', $path)->getStore();
 *   $context->set('_execution_store', $store);
 */
final class TrackingEngine implements TrackingEngineInterface
{
    public function __construct(
        private readonly TrackingRegistry $registry,
    ) {}

    // ─── Static Entry Points ──────────────────────────────────────────────────

    /**
     * Create a builder using a named driver from the default registry.
     *
     * This is the primary zero-config entry point:
     *   TrackingEngine::using('jsonfile', '/var/tracking')->record($event);
     *
     * @param string      $driver Driver name (e.g. 'jsonfile', 'sqlite', 'memory', 'null').
     * @param string|null $path   Filesystem path for file-backed drivers.
     */
    public static function using(string $driver, ?string $path = null): TrackingBuilder
    {
        return new TrackingBuilder(
            self::createDefault()->registry->resolve($driver, $path),
        );
    }

    /**
     * Create a builder wrapping a custom ExecutionStoreInterface.
     *
     * Bypasses the registry entirely — use for dependency injection scenarios
     * where you already have a configured store instance.
     *
     *   $tracker = TrackingEngine::withStore(new RedisExecutionStore($redis));
     */
    public static function withStore(ExecutionStoreInterface $store): TrackingBuilder
    {
        return new TrackingBuilder($store);
    }

    /**
     * Create a builder wrapping a NullExecutionStore (tracking disabled).
     *
     * All operations are silently ignored. Useful for:
     * - Disabling tracking in development/testing
     * - Providing a safe default when no store is configured
     *
     *   $tracker = TrackingEngine::null();
     *   $tracker->record($event); // no-op
     */
    public static function null(): TrackingBuilder
    {
        return new TrackingBuilder(new NullExecutionStore());
    }

    /**
     * Create an engine with a custom provider added to the default registry.
     *
     * The provider is checked during resolve() when no factory matches.
     *
     *   $engine = TrackingEngine::withProvider(new RedisStoreProvider());
     *   $tracker = $engine->make('redis', 'localhost:6379');
     */
    public static function withProvider(StoreProviderInterface $provider): self
    {
        $registry = TrackingRegistry::createDefault();
        $registry->addProvider($provider);

        return new self($registry);
    }

    /**
     * Create an engine with a custom registry.
     *
     *   $engine = TrackingEngine::withRegistry($myRegistry);
     *   $tracker = $engine->make('custom-driver');
     */
    public static function withRegistry(TrackingRegistry $registry): self
    {
        return new self($registry);
    }

    // ─── Instance Methods ─────────────────────────────────────────────────────

    /**
     * Create a builder using a named driver from this engine's registry.
     *
     * Named `make()` (not `using()`) because PHP does not allow the same method
     * name to be both static and non-static in the same class.
     *
     *   $engine = new TrackingEngine(registry: $registry);
     *   $tracker = $engine->make('sqlite', '/path');
     */
    public function make(string $driver, ?string $path = null): TrackingBuilder
    {
        return new TrackingBuilder(
            $this->registry->resolve($driver, $path),
        );
    }

    /**
     * Get all driver names known to this engine's registry.
     *
     * @return list<string>
     */
    public function getKnownDrivers(): array
    {
        return $this->registry->getKnownDrivers();
    }

    /**
     * Check whether a specific driver name is available.
     */
    public function hasDriver(string $driver): bool
    {
        return $this->registry->hasDriver($driver);
    }

    /**
     * Get all default driver names (from DefaultStoreCatalog).
     *
     * @return list<string>
     */
    public static function getDefaultDrivers(): array
    {
        return DefaultStoreCatalog::getKnownDrivers();
    }

    // ─── Internal ─────────────────────────────────────────────────────────────

    private static function createDefault(): self
    {
        return new self(
            registry: TrackingRegistry::createDefault(),
        );
    }
}
