<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests;

use LayBot\Ai\DTO\ChatRequest;
use LayBot\Ai\Provider\Gemini\GeminiRequestMapper;
use PHPUnit\Framework\TestCase;

final class GeminiRequestMapperTest extends TestCase
{
    public function testMapsSystemAndUserMessages(): void
    {
        $request = new ChatRequest(
            model: 'gemini-test',
            messages: [
                [
                    'role' => 'system',
                    'content' => '你是一名助手。',
                ],
                [
                    'role' => 'user',
                    'content' => '你好',
                ],
            ],
            parameters: [
                'temperature' => 0.5,
                'max_tokens' => 100,
            ]
        );

        $payload = (new GeminiRequestMapper())
            ->map($request);

        self::assertSame(
            '你是一名助手。',
            $payload['systemInstruction']['parts'][0]['text']
        );

        self::assertSame(
            'user',
            $payload['contents'][0]['role']
        );

        self::assertSame(
            '你好',
            $payload['contents'][0]['parts'][0]['text']
        );

        self::assertSame(
            100,
            $payload['generationConfig']['maxOutputTokens']
        );
    }

    public function testMapsBase64Image(): void
    {
        $request = new ChatRequest(
            model: 'gemini-test',
            messages: [[
                'role' => 'user',
                'content' => [[
                    'type' => 'image_url',
                    'image_url' => [
                        'url' =>
                            'data:image/png;base64,AAAA',
                    ],
                ]],
            ]]
        );

        $payload = (new GeminiRequestMapper())
            ->map($request);

        $part = $payload['contents'][0]['parts'][0];

        self::assertSame(
            'image/png',
            $part['inlineData']['mimeType']
        );

        self::assertSame(
            'AAAA',
            $part['inlineData']['data']
        );
    }
}
