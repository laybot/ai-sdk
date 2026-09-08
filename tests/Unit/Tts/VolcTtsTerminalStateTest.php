<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests\Unit\Tts;

use LayBot\Ai\Exception\ProtocolException;
use LayBot\Ai\Provider\VolcSpeech\Tts\VolcTtsPayloadState;
use PHPUnit\Framework\TestCase;

final class VolcTtsTerminalStateTest extends TestCase
{
    public function testRejectsAudioAfterSessionFinished(): void
    {
        $state = new VolcTtsPayloadState(
            provider: 'volc-speech',
            clientRequestId: 'request-1',
            onEvent: static function (): void {
            }
        );

        $state->consume(152, [
            'code' => 20_000_000,
            'message' => 'OK',
            'usage' => [
                'text_words' => 2,
            ],
        ]);

        $this->expectException(
            ProtocolException::class
        );

        $state->consume(352, [
            'code' => 0,
            'data' => base64_encode('invalid-late-audio'),
        ]);
    }

    public function testRejectsDuplicateTerminalEvent(): void
    {
        $state = new VolcTtsPayloadState(
            provider: 'volc-speech',
            clientRequestId: 'request-1',
            onEvent: static function (): void {
            }
        );

        $state->consume(152, [
            'code' => 20_000_000,
            'message' => 'OK',
        ]);

        $this->expectException(
            ProtocolException::class
        );

        $state->consume(152, [
            'code' => 20_000_000,
            'message' => 'OK',
        ]);
    }
}
