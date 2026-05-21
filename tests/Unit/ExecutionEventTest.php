<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Tests\Unit;

use DateTimeImmutable;
use DateTimeInterface;
use PHPUnit\Framework\TestCase;
use Token27\NexusAI\Tracking\Core\DynamicBag;
use Token27\NexusAI\Tracking\Core\ExecutionEvent;
use Token27\NexusAI\Tracking\Enum\ExecutionEventType;

final class ExecutionEventTest extends TestCase
{
    public function testConstructionAndProperties(): void
    {
        $timestamp = new DateTimeImmutable('2026-05-15T10:00:00+00:00');

        $event = new ExecutionEvent(
            id: 'evt-001',
            runId: 'run-001',
            parentId: null,
            eventType: ExecutionEventType::CHAIN_STARTED,
            timestamp: $timestamp,
            data: ['content_type' => 'article', 'chain_name' => 'seo-article'],
        );

        static::assertSame('evt-001', $event->id);
        static::assertSame('run-001', $event->runId);
        static::assertNull($event->parentId);
        static::assertSame(ExecutionEventType::CHAIN_STARTED, $event->eventType);
        static::assertSame($timestamp, $event->timestamp);
        static::assertSame('article', $event->data['content_type']);
    }

    public function testConstructionWithParentId(): void
    {
        $event = new ExecutionEvent(
            id: 'evt-002',
            runId: 'run-001',
            parentId: 'evt-001',
            eventType: ExecutionEventType::STEP_STARTED,
            timestamp: new DateTimeImmutable('2026-05-15T10:00:01+00:00'),
            data: [],
        );

        static::assertSame('evt-001', $event->parentId);
    }

    public function testToArray(): void
    {
        $timestamp = new DateTimeImmutable('2026-05-15T10:00:00+00:00');

        $event = new ExecutionEvent(
            id: 'evt-001',
            runId: 'run-001',
            parentId: 'evt-000',
            eventType: ExecutionEventType::PROMPT_EXECUTED,
            timestamp: $timestamp,
            data: ['model' => 'gpt-4o', 'tokens' => 1500, 'cost_usd' => 0.045],
        );

        $array = $event->toArray();

        static::assertSame('evt-001', $array['id']);
        static::assertSame('run-001', $array['run_id']);
        static::assertSame('evt-000', $array['parent_id']);
        static::assertSame('prompt.executed', $array['event_type']);
        static::assertSame('2026-05-15T10:00:00+00:00', $array['timestamp']);
        static::assertSame('gpt-4o', $array['data']['model']);
        static::assertSame(1500, $array['data']['tokens']);
        static::assertSame(0.045, $array['data']['cost_usd']);
    }

    public function testAsBagReturnsDynamicBag(): void
    {
        $event = new ExecutionEvent(
            id: 'evt-001',
            runId: 'run-001',
            parentId: null,
            eventType: ExecutionEventType::PROMPT_EXECUTED,
            timestamp: new DateTimeImmutable(),
            data: ['nested' => ['foo' => 'bar']],
        );

        $bag = $event->asBag();

        static::assertInstanceOf(DynamicBag::class, $bag);
        static::assertSame('bar', $bag->get('nested.foo'));
    }

    public function testAsJsonReturnsValidJsonString(): void
    {
        $event = new ExecutionEvent(
            id: 'evt-001',
            runId: 'run-001',
            parentId: null,
            eventType: ExecutionEventType::PROMPT_EXECUTED,
            timestamp: new DateTimeImmutable(),
            data: ['foo' => 'bar'],
        );

        $json = $event->asJson();
        $decoded = json_decode($json, true);

        static::assertIsArray($decoded);
        static::assertArrayNotHasKey('id', $decoded);
        static::assertSame('bar', $decoded['foo']);
    }

    public function testFromArray(): void
    {
        $raw = [
            'id' => 'evt-003',
            'run_id' => 'run-002',
            'parent_id' => null,
            'event_type' => 'chain.completed',
            'timestamp' => '2026-05-15T12:00:00+00:00',
            'data' => ['content_type' => 'social', 'cost_usd' => 0.01],
        ];

        $event = ExecutionEvent::fromArray($raw);

        static::assertSame('evt-003', $event->id);
        static::assertSame('run-002', $event->runId);
        static::assertNull($event->parentId);
        static::assertSame(ExecutionEventType::CHAIN_COMPLETED, $event->eventType);
        static::assertSame('2026-05-15T12:00:00+00:00', $event->timestamp->format(DateTimeInterface::ATOM));
        static::assertSame('social', $event->data['content_type']);
    }

    public function testRoundTrip(): void
    {
        $original = new ExecutionEvent(
            id: 'evt-rt',
            runId: 'run-rt',
            parentId: 'evt-parent',
            eventType: ExecutionEventType::TRANSFORM_COMPLETED,
            timestamp: new DateTimeImmutable('2026-01-01T00:00:00+00:00'),
            data: ['key' => 'value', 'nested' => ['a' => 1]],
        );

        $array = $original->toArray();
        $restored = ExecutionEvent::fromArray($array);

        static::assertSame($original->id, $restored->id);
        static::assertSame($original->runId, $restored->runId);
        static::assertSame($original->parentId, $restored->parentId);
        static::assertSame($original->eventType, $restored->eventType);
        static::assertSame(
            $original->timestamp->format(DateTimeInterface::ATOM),
            $restored->timestamp->format(DateTimeInterface::ATOM),
        );
        static::assertSame($original->data, $restored->data);
    }
}
