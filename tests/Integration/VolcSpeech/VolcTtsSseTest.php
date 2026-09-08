<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests\Integration\VolcSpeech;

use LayBot\Ai\Enum\TtsStreamEventType;
use LayBot\Ai\Tests\Support\Integration;
use LayBot\Ai\Vendor\VolcSpeech;
use PHPUnit\Framework\TestCase;

final class VolcTtsSseTest extends TestCase
{
    public function testSseSynthesis(): void
    {
        if (!Integration::enabled()) {
            self::markTestSkipped(
                'live integration tests are disabled'
            );
        }

        $apiKey = Integration::env(
            'VOLC_SPEECH_API_KEY'
        );

        $resourceId = Integration::env(
            'VOLC_TTS_RESOURCE_ID'
        );

        $model = Integration::env(
            'VOLC_TTS_MODEL'
        );

        $speaker = Integration::env(
            'VOLC_TTS_SPEAKER'
        );

        if (
            $apiKey === null
            || $resourceId === null
            || $model === null
            || $speaker === null
        ) {
            self::markTestSkipped(
                'Volc TTS environment is incomplete'
            );
        }

        $speech = new VolcSpeech([
            'api_key' => $apiKey,
            'options' => [
                'tts_resource_id' => $resourceId,
                'tts_model' => $model,
            ],
        ]);

        $audio = '';

        $result = $speech
            ->tts()
            ->sse()
            ->streamSse(
                request: [
                    'text' => '你好，这是一段测试。',
                    'speaker' => $speaker,
                    'audio' => [
                        'format' => 'mp3',
                        'sample_rate' => 24000,
                        'bit_rate' => 64000,
                    ],
                ],
                onEvent: static function (
                    $event
                ) use (&$audio): void {
                    if (
                        $event->type
                        === TtsStreamEventType::AUDIO_CHUNK
                    ) {
                        $audio .=
                            $event->audio->audio;
                    }
                }
            );

        self::assertTrue($result->completed);
        self::assertNotSame('', $audio);
        self::assertSame(
            strlen($audio),
            $result->audioBytes
        );
    }
}
