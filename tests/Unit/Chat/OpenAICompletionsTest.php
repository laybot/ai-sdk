<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests\Unit\Chat;

use LayBot\Ai\AiClient;
use LayBot\Ai\DTO\ChatResult;
use LayBot\Ai\DTO\ChatStreamResult;
use LayBot\Ai\Tests\Support\FakeRequestClient;
use LayBot\Ai\Tests\Support\FakeRequestClientFactory;
use LayBot\Request\DTO\Response;
use LayBot\Request\DTO\SseEvent;
use LayBot\Request\Enum\StreamTermination;
use PHPUnit\Framework\TestCase;

final class OpenAICompletionsTest extends TestCase
{
    public function testNonStreamingUsesStreamFalse(): void
    {
        $fake = new FakeRequestClient();

        $fake->response = new Response(
            status: 200,
            headers: [
                'x-request-id' => ['request-1'],
            ],
            body: json_encode([
                'id' => 'chatcmpl-1',
                'object' => 'chat.completion',
                'model' => 'test-model',
                'choices' => [[
                    'index' => 0,
                    'message' => [
                        'role' => 'assistant',
                        'content' => '你好',
                    ],
                    'finish_reason' => 'stop',
                ]],
                'usage' => [
                    'prompt_tokens' => 2,
                    'completion_tokens' => 1,
                    'total_tokens' => 3,
                ],
            ], JSON_THROW_ON_ERROR),
            url:
            'https://api.openai.com/v1/chat/completions',
            durationMs: 1,
        );

        $ai = new AiClient([
            'request_client_factory' =>
                new FakeRequestClientFactory($fake),

            'providers' => [
                'openai' => [
                    'api_key' => 'test-key',
                ],
            ],
        ]);

        $result = $ai
            ->provider('openai')
            ->chat()
            ->completions([
                'model' => 'test-model',
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => '你好',
                    ],
                ],
                'stream' => false,
            ]);

        self::assertInstanceOf(
            ChatResult::class,
            $result
        );

        self::assertSame('你好', $result->text);

        self::assertFalse(
            $fake->requests[0]
            ['options']
            ['json']
            ['stream']
        );

        self::assertSame(
            'Bearer test-key',
            $fake->requests[0]
            ['options']
            ['headers']
            ['Authorization']
        );
    }

    public function testStreamingUsesSimpleCallback(): void
    {
        $fake = new FakeRequestClient();

        $fake->streamTermination =
            StreamTermination::DONE_TOKEN;

        $fake->sseEvents = [
            new SseEvent(json_encode([
                'id' => 'chatcmpl-1',
                'model' => 'test-model',
                'choices' => [[
                    'index' => 0,
                    'delta' => [
                        'role' => 'assistant',
                        'content' => '你',
                    ],
                    'finish_reason' => null,
                ]],
            ], JSON_THROW_ON_ERROR)),

            new SseEvent(json_encode([
                'id' => 'chatcmpl-1',
                'model' => 'test-model',
                'choices' => [[
                    'index' => 0,
                    'delta' => [
                        'content' => '好',
                    ],
                    'finish_reason' => 'stop',
                ]],
            ], JSON_THROW_ON_ERROR)),

            new SseEvent(json_encode([
                'id' => 'chatcmpl-1',
                'model' => 'test-model',
                'choices' => [],
                'usage' => [
                    'prompt_tokens' => 2,
                    'completion_tokens' => 2,
                    'total_tokens' => 4,
                ],
            ], JSON_THROW_ON_ERROR)),
        ];

        $ai = new AiClient([
            'request_client_factory' =>
                new FakeRequestClientFactory($fake),

            'providers' => [
                'openai' => [
                    'api_key' => 'test-key',
                ],
            ],
        ]);

        $received = '';

        $result = $ai
            ->provider('openai')
            ->chat()
            ->completions(
                request: [
                    'model' => 'test-model',
                    'messages' => [
                        [
                            'role' => 'user',
                            'content' => '你好',
                        ],
                    ],
                    'stream' => true,
                ],
                callbacks: [
                    'on_text_delta' =>
                        static function (
                            string $text
                        ) use (&$received): void {
                            $received .= $text;
                        },
                ]
            );

        self::assertInstanceOf(
            ChatStreamResult::class,
            $result
        );

        self::assertSame('你好', $received);
        self::assertSame('你好', $result->text);
        self::assertSame(4, $result->usage->totalTokens);

        self::assertTrue(
            $fake->requests[0]
            ['options']
            ['json']
            ['stream']
        );
    }
}
