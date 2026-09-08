<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests\Unit\Provider;

use LayBot\Ai\DTO\ChatRequest;
use LayBot\Ai\Exception\ValidationException;
use LayBot\Ai\Provider\Gemini\GeminiRequestMapper;
use PHPUnit\Framework\TestCase;

final class GeminiUrlMappingTest extends TestCase
{
    public function testRejectsArbitraryImageUrl(): void
    {
        $request = new ChatRequest(
            model: 'gemini-test',
            messages: [[
                'role' => 'user',
                'content' => [[
                    'type' => 'image_url',
                    'image_url' => [
                        'url' =>
                            'https://example.com/image.png',
                    ],
                ]],
            ]]
        );

        $this->expectException(
            ValidationException::class
        );

        (new GeminiRequestMapper())->map($request);
    }

    public function testAcceptsExplicitFileUri(): void
    {
        $request = new ChatRequest(
            model: 'gemini-test',
            messages: [[
                'role' => 'user',
                'content' => [[
                    'type' => 'image_url',
                    'image_url' => [
                        'file_uri' =>
                            'https://generativelanguage.googleapis.com/'
                            . 'v1beta/files/test-file',
                        'mime_type' => 'image/png',
                    ],
                ]],
            ]]
        );

        $payload = (new GeminiRequestMapper())
            ->map($request);

        self::assertSame(
            'image/png',
            $payload['contents'][0]
            ['parts'][0]
            ['fileData']
            ['mimeType']
        );
    }
}
