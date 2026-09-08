<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests\Unit\Tts;

use LayBot\Ai\DTO\Tts\BidirectionalTtsRequest;
use LayBot\Ai\DTO\Tts\TtsAudioConfig;
use PHPUnit\Framework\TestCase;

final class BidirectionalTtsRequestTest extends TestCase
{
    public function testBuildsStartSessionPayload(): void
    {
        $request = new BidirectionalTtsRequest(
            speaker: 'S_VG05v9G12',
            model: 'seed-tts-2.0-standard',
            audio: new TtsAudioConfig(
                format: 'pcm',
                sampleRate: 24000,
                bitRate: null
            ),
            uid: 'user-1',
            additions: [
                'section_id' => 'section-1',
            ]
        );

        $payload = $request->startSessionPayload();

        self::assertSame(
            'S_VG05v9G12',
            $payload['req_params']['speaker']
        );

        self::assertSame(
            'seed-tts-2.0-standard',
            $payload['req_params']['model']
        );

        self::assertSame(
            'pcm',
            $payload['req_params']
            ['audio_params']
            ['format']
        );

        self::assertSame(
            24000,
            $payload['req_params']
            ['audio_params']
            ['sample_rate']
        );

        self::assertArrayNotHasKey(
            'bit_rate',
            $payload['req_params']['audio_params']
        );

        self::assertSame(
            'user-1',
            $payload['user']['uid']
        );

        $additions = json_decode(
            $payload['req_params']['additions'],
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        self::assertSame(
            'section-1',
            $additions['section_id']
        );
    }

    public function testBuildsTaskPayload(): void
    {
        $request = new BidirectionalTtsRequest(
            speaker: 'S_VG05v9G12'
        );

        self::assertSame(
            [
                'req_params' => [
                    'text' => '你好',
                ],
            ],
            $request->taskPayload('你好')
        );
    }
}
