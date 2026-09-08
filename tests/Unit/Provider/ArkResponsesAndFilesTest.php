<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests\Unit\Provider;

use LayBot\Ai\AiClient;
use LayBot\Ai\Tests\Support\FakeRequestClient;
use LayBot\Ai\Tests\Support\FakeRequestClientFactory;
use LayBot\Request\DTO\Response;
use PHPUnit\Framework\TestCase;

final class ArkResponsesAndFilesTest extends TestCase
{
    public function testArkResponsesUsesApiV3Endpoint(): void
    {
        $fake = new FakeRequestClient();

        $fake->response = new Response(
            status: 200,
            headers: [
                'x-request-id' => ['request-1'],
            ],
            body: json_encode([
                'id' => 'resp-1',
                'model' => 'doubao-test',
                'status' => 'completed',
                'output' => [[
                    'type' => 'message',
                    'content' => [[
                        'type' => 'output_text',
                        'text' => '你好',
                    ]],
                ]],
                'usage' => [
                    'input_tokens' => 2,
                    'output_tokens' => 1,
                    'total_tokens' => 3,
                ],
            ], JSON_THROW_ON_ERROR),
            url:
            'https://ark.cn-beijing.volces.com/'
            . 'api/v3/responses',
            durationMs: 1.0,
        );

        $ai = new AiClient([
            'request_client_factory' =>
                new FakeRequestClientFactory($fake),

            'providers' => [
                'ark' => [
                    'api_key' => 'test-key',
                ],
            ],
        ]);

        $result = $ai
            ->provider('ark')
            ->responses()
            ->create([
                'model' => 'doubao-test',
                'input' => '你好',
            ]);

        self::assertSame('你好', $result->text);

        self::assertSame(
            '/api/v3/responses',
            $fake->requests[0]['path']
        );

        self::assertSame(
            'Bearer test-key',
            $fake->requests[0]
            ['options']
            ['headers']
            ['Authorization']
        );
    }

    public function testArkFilesUsesApiV3Endpoint(): void
    {
        $fake = new FakeRequestClient();

        $fake->response = new Response(
            status: 200,
            headers: [],
            body: json_encode([
                'id' => 'file-1',
                'object' => 'file',
                'purpose' => 'user_data',
            ], JSON_THROW_ON_ERROR),
            url:
            'https://ark.cn-beijing.volces.com/'
            . 'api/v3/files',
            durationMs: 1.0,
        );

        $file = tempnam(
            sys_get_temp_dir(),
            'ark-file-'
        );

        self::assertNotFalse($file);

        file_put_contents($file, 'test');

        try {
            $ai = new AiClient([
                'request_client_factory' =>
                    new FakeRequestClientFactory($fake),

                'providers' => [
                    'ark' => [
                        'api_key' => 'test-key',
                    ],
                ],
            ]);

            $result = $ai
                ->provider('ark')
                ->files()
                ->upload(
                    $file,
                    'user_data'
                );

            self::assertSame(
                'file-1',
                $result->id()
            );

            self::assertSame(
                '/api/v3/files',
                $fake->requests[0]['path']
            );
        } finally {
            @unlink($file);
        }
    }
}
