<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests\Integration\Gemini;

use LayBot\Ai\Tests\Support\Integration;
use LayBot\Ai\Vendor\Gemini;
use PHPUnit\Framework\TestCase;

final class GeminiChatTest extends TestCase
{
    public function testNonStreamingChat(): void
    {
        if (!Integration::enabled()) {
            self::markTestSkipped(
                'live integration tests are disabled'
            );
        }

        $apiKey = Integration::env(
            'GEMINI_API_KEY'
        );

        $model = Integration::env(
            'GEMINI_CHAT_MODEL'
        );

        if ($apiKey === null || $model === null) {
            self::markTestSkipped(
                'Gemini integration environment is incomplete'
            );
        }

        $gemini = new Gemini([
            'api_key' => $apiKey,
        ]);

        $result = $gemini->chat()->completions([
            'model' => $model,
            'messages' => [
                [
                    'role' => 'user',
                    'content' => '只回复 OK',
                ],
            ],
            'stream' => false,
            'max_tokens' => 10,
        ]);

        self::assertNotSame(
            '',
            trim($result->text)
        );
    }
}
