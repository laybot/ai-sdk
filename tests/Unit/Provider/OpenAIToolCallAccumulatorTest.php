<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests\Unit\Provider;

use LayBot\Ai\Provider\OpenAICompatible\OpenAIToolCallAccumulator;
use PHPUnit\Framework\TestCase;

final class OpenAIToolCallAccumulatorTest extends TestCase
{
    public function testMergesArgumentsByChoiceAndIndex(): void
    {
        $accumulator = new OpenAIToolCallAccumulator();

        $accumulator->append(0, [
            'index' => 0,
            'id' => 'call_1',
            'type' => 'function',
            'function' => [
                'name' => 'get_weather',
                'arguments' => '{"city"',
            ],
        ]);

        $accumulator->append(0, [
            'index' => 0,
            'function' => [
                'arguments' => ':"北京"',
            ],
        ]);

        $accumulator->append(0, [
            'index' => 0,
            'function' => [
                'arguments' => '}',
            ],
        ]);

        $calls = $accumulator->all();

        self::assertCount(1, $calls);
        self::assertSame('call_1', $calls[0]['id']);
        self::assertSame(
            'get_weather',
            $calls[0]['function']['name']
        );
        self::assertSame(
            '{"city":"北京"}',
            $calls[0]['function']['arguments']
        );
    }

    public function testKeepsParallelCallsSeparate(): void
    {
        $accumulator = new OpenAIToolCallAccumulator();

        $accumulator->append(0, [
            'index' => 0,
            'id' => 'call_1',
            'function' => [
                'name' => 'first',
                'arguments' => '{}',
            ],
        ]);

        $accumulator->append(0, [
            'index' => 1,
            'id' => 'call_2',
            'function' => [
                'name' => 'second',
                'arguments' => '{}',
            ],
        ]);

        self::assertCount(2, $accumulator->all());
    }
}
