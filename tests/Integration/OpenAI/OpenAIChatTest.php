<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests\Integration\OpenAI;

use LayBot\Ai\DTO\ChatResult;
use LayBot\Ai\DTO\ChatStreamResult;
use LayBot\Ai\Tests\Support\Integration;
use LayBot\Ai\Vendor\OpenAI;
use PHPUnit\Framework\TestCase;

final class OpenAIChatTest extends TestCase
{
    private string $apiKey;
    private string $model;

    protected function setUp(): void
    {
        if (!Integration::enabled()) {
            self::markTestSkipped(
                'live integration tests are disabled'
            );
        }

        $apiKey = Integration::env(
            'OPENAI_API_KEY'
        );

        $model = Integration::env(
            'OPENAI_CHAT_MODEL'
        );

        if ($apiKey === null || $model === null) {
            self::markTestSkipped(
                'OpenAI integration environment is incomplete'
            );
        }

        $this->apiKey = $apiKey;
        $this->model = $model;
    }

    public function testNonStreamingChat(): void
    {
        $openai = new OpenAI([
            'api_key' => $this->apiKey,
        ]);

        $result = $openai->chat()->completions([
            'model' => $this->model,
            'messages' => [
                [
                    'role' => 'user',
                    'content' => '只回复 OK',
                ],
            ],
            'stream' => false,
            'max_tokens' => 10,
        ]);

        self::assertInstanceOf(
            ChatResult::class,
            $result
        );

        self::assertNotSame(
            '',
            trim($result->text)
        );
    }

    public function testStreamingChat(): void
    {
        $openai = new OpenAI([
            'api_key' => $this->apiKey,
        ]);

        $received = '';

        $result = $openai->chat()->completions(
            request: [
                'model' => $this->model,
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => '只回复 OK',
                    ],
                ],
                'stream' => true,
                'max_tokens' => 10,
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

        self::assertNotSame('', trim($received));
        self::assertSame(
            $result->text,
            $received
        );
    }
}
