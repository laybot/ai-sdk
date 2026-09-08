<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests\Unit\Provider;

use LayBot\Ai\DTO\ChatRequest;
use LayBot\Ai\Provider\Anthropic\AnthropicRequestMapper;
use PHPUnit\Framework\TestCase;

final class AnthropicToolChoiceTest extends TestCase
{
    public function testNoneRemovesTools(): void
    {
        $request = new ChatRequest(
            model: 'claude-test',
            messages: [[
                'role' => 'user',
                'content' => '不要调用工具',
            ]],
            parameters: [
                'tools' => [[
                    'type' => 'function',
                    'function' => [
                        'name' => 'test_tool',
                        'parameters' => [
                            'type' => 'object',
                            'properties' => [],
                        ],
                    ],
                ]],
                'tool_choice' => 'none',
            ]
        );

        $payload = (new AnthropicRequestMapper())
            ->map($request);

        self::assertArrayNotHasKey(
            'tools',
            $payload
        );

        self::assertArrayNotHasKey(
            'tool_choice',
            $payload
        );
    }
}
