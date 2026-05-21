<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Token27\NexusAI\Tracking\Core\EventData;

final class EventDataTest extends TestCase
{
    public function testCreateProducesEmptyPayload(): void
    {
        $data = EventData::create();
        static::assertSame([], $data->toArray());
    }

    public function testAllStandardSetters(): void
    {
        $data = EventData::create()
            ->withModel('gpt-4o')
            ->withProvider('openai')
            ->withCostUsd(0.05)
            ->withTokens(1250)
            ->withLatencyMs(1500.0)
            ->with('error', 'timeout');

        $arr = $data->toArray();

        static::assertSame('gpt-4o', $arr['model']);
        static::assertSame('openai', $arr['provider']);
        static::assertSame(0.05, $arr['cost_usd']);
        static::assertSame(1250, $arr['tokens']);
        static::assertSame(1500.0, $arr['latency_ms']);
        static::assertSame('timeout', $arr['error']);
    }

    public function testWithEscapeHatch(): void
    {
        $data = EventData::create()->with('my_metric', 42);
        static::assertSame(42, $data->get('my_metric'));
        static::assertTrue($data->has('my_metric'));
    }

    public function testMergeOverridesConflictingKeys(): void
    {
        $base = EventData::create()->withModel('gpt-4o')->withCostUsd(0.05);
        $override = EventData::create()->withModel('claude-3.5-sonnet');

        $base->merge($override);

        static::assertSame('claude-3.5-sonnet', $base->get('model'));
        static::assertSame(0.05, $base->get('cost_usd')); // untouched
    }

    public function testHasReturnsFalseForMissingKey(): void
    {
        $data = EventData::create();
        static::assertFalse($data->has('model'));
    }

    public function testGetReturnsDefaultForMissingKey(): void
    {
        $data = EventData::create();
        static::assertSame('default', $data->get('missing_key', 'default'));
    }

    public function testSettersAreChainable(): void
    {
        // Verify all setters return static (same instance)
        $data = EventData::create();
        $returned = $data->withModel('gpt-4o');
        static::assertSame($data, $returned);
    }
}
