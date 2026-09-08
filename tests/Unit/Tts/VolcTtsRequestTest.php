<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests;

use LayBot\Ai\DTO\Tts\TtsAudioConfig;
use LayBot\Ai\DTO\Tts\TtsRequest;
use PHPUnit\Framework\TestCase;

final class VolcTtsRequestTest extends TestCase
{
    public function testBuildsVerifiedVoiceCloneRequest(): void
    {
        $request = new TtsRequest(
            text: '你好，这是一段语音合成测试。',
            speaker: 'S_VG05v9G12',
            resourceId: 'seed-icl-2.0',
            model: 'seed-tts-2.0-standard',
            audio: new TtsAudioConfig(
                format: 'mp3',
                sampleRate: 24000,
                bitRate: 64000
            ),
            additions: [
                'tone_fidelity' => true,
                'section_id' => 'section-1',
            ]
        );

        $payload = $request->toPayload();

        self::assertSame(
            '你好，这是一段语音合成测试。',
            $payload['req_params']['text']
        );

        self::assertSame(
            'S_VG05v9G12',
            $payload['req_params']['speaker']
        );

        self::assertSame(
            'seed-tts-2.0-standard',
            $payload['req_params']['model']
        );

        self::assertSame(
            24000,
            $payload['req_params']
            ['audio_params']
            ['sample_rate']
        );

        $additions = json_decode(
            $payload['req_params']['additions'],
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        self::assertTrue(
            $additions['tone_fidelity']
        );

        self::assertSame(
            'section-1',
            $additions['section_id']
        );
    }
}
