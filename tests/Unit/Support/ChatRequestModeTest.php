<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests\Unit\Support;

use LayBot\Ai\DTO\ChatRequest;
use LayBot\Ai\Exception\ValidationException;
use LayBot\Ai\Support\ChatRequestMode;
use PHPUnit\Framework\TestCase;

final class ChatRequestModeTest extends TestCase
{
    public function testDefaultsToNonStreaming(): void
    {
        self::assertFalse(
            ChatRequestMode::streamRequested([
                'model' => 'model',
                'messages' => [
                    ['role' => 'user', 'content' => 'hi'],
                ],
            ])
        );
    }

    public function testReadsStreamTrue(): void
    {
        self::assertTrue(
            ChatRequestMode::streamRequested([
                'model' => 'model',
                'messages' => [],
                'stream' => true,
            ])
        );
    }

    public function testRejectsStringStreamValue(): void
    {
        $this->expectException(
            ValidationException::class
        );

        ChatRequestMode::streamRequested([
            'stream' => 'true',
        ]);
    }

    public function testCreateRejectsStreamTrue(): void
    {
        $this->expectException(
            ValidationException::class
        );

        ChatRequestMode::assertNonStreaming([
            'stream' => true,
        ]);
    }

    public function testStreamRejectsStreamFalse(): void
    {
        $this->expectException(
            ValidationException::class
        );

        ChatRequestMode::assertStreaming([
            'stream' => false,
        ]);
    }

    public function testReadsDtoStream(): void
    {
        $request = new ChatRequest(
            model: 'model',
            messages: [
                ['role' => 'user', 'content' => 'hi'],
            ],
            parameters: [
                'stream' => true,
            ]
        );

        self::assertTrue(
            ChatRequestMode::streamRequested($request)
        );
    }
}
