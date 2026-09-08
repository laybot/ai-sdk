<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests;

use LayBot\Ai\DTO\ChatRequest;
use LayBot\Ai\Provider\Anthropic\AnthropicRequestMapper;
use PHPUnit\Framework\TestCase;

final class AnthropicRequestMapperTest extends TestCase
{
    public function testMapsSystemSeparately(): void
    {
        $request = new ChatRequest(
            model: 'claude-test',
            messages: [
                [
                    'role' => 'system',
                    'content' => '系统指令',
                ],
                [
                    'role' => 'user',
                    'content' => '你好',
                ],
            ],
            parameters: [
                'max_tokens' => 1024,
            ]
        );

        $payload = (new AnthropicRequestMapper())
            ->map($request);

        self::assertSame(
            '系统指令',
            $payload['system'][0]['text']
        );

        self::assertSame(
            '你好',
            $payload['messages'][0]['content'][0]['text']
        );

        self::assertSame(1024, $payload['max_tokens']);
    }

    public function testMapsOpenAiFunctionTool(): void
    {
        $request = new ChatRequest(
            model: 'claude-test',
            messages: [[
                'role' => 'user',
                'content' => '查询天气',
            ]],
            parameters: [
                'tools' => [[
                    'type' => 'function',
                    'function' => [
                        'name' => 'get_weather',
                        'description' => '查询天气',
                        'parameters' => [
                            'type' => 'object',
                            'properties' => [
                                'city' => [
                                    'type' => 'string',
                                ],
                            ],
                            'required' => ['city'],
                        ],
                    ],
                ]],
            ]
        );

        $payload = (new AnthropicRequestMapper())
            ->map($request);

        self::assertSame(
            'get_weather',
            $payload['tools'][0]['name']
        );

        self::assertSame(
            'object',
            $payload['tools'][0]['input_schema']['type']
        );
    }
}
