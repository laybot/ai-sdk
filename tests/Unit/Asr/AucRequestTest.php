<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests;

use LayBot\Ai\DTO\Asr\AucRequest;
use PHPUnit\Framework\TestCase;

final class AucRequestTest extends TestCase
{
    public function testBuildsAucPayload(): void
    {
        $request = AucRequest::fromArray([
            'resource_id' => 'volc.seedasr.auc',

            'audio' => [
                'url' =>
                    'https://example.com/audio.m4a',
                'format' => 'm4a',
                'codec' => 'raw',
                'rate' => 16000,
                'bits' => 16,
                'channel' => 1,
                'language' => 'zh-CN',
            ],

            'request' => [
                'model_name' => 'bigmodel',
                'show_utterances' => true,

                'corpus' => [
                    'context' => [
                        'hotwords' => [
                            ['word' => '小毅AI'],
                        ],
                    ],
                ],
            ],
        ]);

        $payload = $request->toPayload();

        self::assertSame(
            'https://example.com/audio.m4a',
            $payload['audio']['url']
        );

        self::assertSame(
            'm4a',
            $payload['audio']['format']
        );

        self::assertSame(
            'bigmodel',
            $payload['request']['model_name']
        );

        self::assertIsString(
            $payload['request']['corpus']['context']
        );
    }
}
