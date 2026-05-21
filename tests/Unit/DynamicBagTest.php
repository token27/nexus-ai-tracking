<?php

declare(strict_types=1);

namespace Token27\NexusAI\Tracking\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Token27\NexusAI\Tracking\Core\DynamicBag;

final class DynamicBagTest extends TestCase
{
    public function testGetSimpleValue(): void
    {
        $bag = DynamicBag::from(['foo' => 'bar']);
        static::assertSame('bar', $bag->get('foo'));
    }

    public function testGetNestedValueViaDotNotation(): void
    {
        $bag = DynamicBag::from([
            'nested' => [
                'target' => 42,
            ],
        ]);

        static::assertSame(42, $bag->get('nested.target'));
    }

    public function testGetReturnsDefaultWhenNotFound(): void
    {
        $bag = DynamicBag::from(['foo' => 'bar']);
        static::assertSame('default', $bag->get('missing.path', 'default'));
    }

    public function testMagicGetterStandard(): void
    {
        $bag = DynamicBag::from(['model' => 'gpt-4o']);
        static::assertSame('gpt-4o', $bag->getModel());
    }

    public function testMagicGetterNestedBag(): void
    {
        $bag = DynamicBag::from([
            'tokens' => [
                'prompt' => 100,
            ],
        ]);

        $tokensBag = $bag->getTokens();
        static::assertInstanceOf(DynamicBag::class, $tokensBag);
        static::assertSame(100, $tokensBag->getPrompt());
    }

    public function testMagicGetterSnakeCaseFallback(): void
    {
        $bag = DynamicBag::from(['prompt_source' => 'web']);
        // The bag should convert getPromptSource() -> prompt_source implicitly
        static::assertSame('web', $bag->getPromptSource());
    }

    public function testMagicGetterCamelCasePreserved(): void
    {
        $bag = DynamicBag::from(['promptSource' => 'web']);
        static::assertSame('web', $bag->getPromptSource());
    }

    public function testHasFunctionality(): void
    {
        $bag = DynamicBag::from([
            'nested' => [
                'exists' => true,
            ],
        ]);

        static::assertTrue($bag->has('nested.exists'));
        static::assertFalse($bag->has('nested.missing'));
        static::assertFalse($bag->has('outer'));
    }

    public function testToJson(): void
    {
        $bag = DynamicBag::from(['foo' => 'bar']);
        static::assertSame('{"foo":"bar"}', $bag->toJson());
        static::assertSame('{"foo":"bar"}', (string) $bag);
    }

    public function testToArray(): void
    {
        $bag = DynamicBag::from(['foo' => 'bar']);
        static::assertSame(['foo' => 'bar'], $bag->toArray());
    }
}
