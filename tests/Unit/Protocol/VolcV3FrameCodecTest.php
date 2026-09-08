<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests;

use LayBot\Ai\Enum\VolcV3Compression;
use LayBot\Ai\Enum\VolcV3Event;
use LayBot\Ai\Enum\VolcV3MessageType;
use LayBot\Ai\Enum\VolcV3Serialization;
use LayBot\Ai\Exception\ProtocolException;
use LayBot\Ai\Protocol\VolcTtsV3\VolcV3FrameCodec;
use PHPUnit\Framework\TestCase;

final class VolcV3FrameCodecTest extends TestCase
{
    public function testEncodesStartConnection(): void
    {
        $codec = new VolcV3FrameCodec();

        $bytes = $codec->encodeJsonEvent(
            VolcV3Event::START_CONNECTION,
            (object)[]
        );

        self::assertSame(0x11, ord($bytes[0]));
        self::assertSame(0x14, ord($bytes[1]));
        self::assertSame(0x11, ord($bytes[2]));

        self::assertSame(
            VolcV3Event::START_CONNECTION->value,
            unpack('Nvalue', substr($bytes, 4, 4))[
            'value'
            ]
        );
    }

    public function testEncodesSessionEventWithSessionId(): void
    {
        $codec = new VolcV3FrameCodec();

        $bytes = $codec->encodeJsonEvent(
            event: VolcV3Event::TASK_REQUEST,
            payload: [
                'req_params' => [
                    'text' => '你好',
                ],
            ],
            sessionId: 'session-123',
        );

        self::assertSame(
            VolcV3Event::TASK_REQUEST->value,
            unpack('Nvalue', substr($bytes, 4, 4))[
            'value'
            ]
        );

        self::assertSame(
            strlen('session-123'),
            unpack('Nvalue', substr($bytes, 8, 4))[
            'value'
            ]
        );

        self::assertSame(
            'session-123',
            substr(
                $bytes,
                12,
                strlen('session-123')
            )
        );
    }

    public function testDecodesJsonSessionResponse(): void
    {
        $sessionId = 'session-123';

        $payload = gzencode(json_encode([
            'code' => 20_000_000,
            'message' => 'OK',
            'usage' => [
                'text_words' => 14,
            ],
        ], JSON_THROW_ON_ERROR));

        self::assertNotFalse($payload);

        $bytes = chr(0x11)
            . chr(
                (
                    VolcV3MessageType::SERVER_FULL_RESPONSE
                        ->value
                    << 4
                )
                | 0x04
            )
            . chr(
                (
                    VolcV3Serialization::JSON->value
                    << 4
                )
                | VolcV3Compression::GZIP->value
            )
            . "\x00"
            . pack(
                'N',
                VolcV3Event::SESSION_FINISHED->value
            )
            . pack('N', strlen($sessionId))
            . $sessionId
            . pack('N', strlen($payload))
            . $payload;

        $frame = (new VolcV3FrameCodec())
            ->decode($bytes);

        self::assertSame(
            VolcV3Event::SESSION_FINISHED->value,
            $frame->event
        );

        self::assertSame(
            $sessionId,
            $frame->sessionId
        );

        self::assertSame(
            20_000_000,
            $frame->jsonPayload()['code']
        );
    }

    public function testDecodesRawAudioResponse(): void
    {
        $sessionId = 'session-123';
        $audio = "\x01\x02\x03\x04";

        $bytes = chr(0x11)
            . chr(
                (
                    VolcV3MessageType::SERVER_AUDIO_RESPONSE
                        ->value
                    << 4
                )
                | 0x04
            )
            . chr(
                (
                    VolcV3Serialization::NONE->value
                    << 4
                )
                | VolcV3Compression::NONE->value
            )
            . "\x00"
            . pack(
                'N',
                VolcV3Event::TTS_RESPONSE->value
            )
            . pack('N', strlen($sessionId))
            . $sessionId
            . pack('N', strlen($audio))
            . $audio;

        $frame = (new VolcV3FrameCodec())
            ->decode($bytes);

        self::assertSame(
            VolcV3Event::TTS_RESPONSE->value,
            $frame->event
        );

        self::assertSame($audio, $frame->payload);
    }

    public function testRejectsMissingSessionId(): void
    {
        $this->expectException(
            ProtocolException::class
        );

        (new VolcV3FrameCodec())->encodeJsonEvent(
            VolcV3Event::START_SESSION,
            []
        );
    }

    public function testRejectsTrailingBytes(): void
    {
        $sessionId = 'session-123';
        $payload = '{}';

        $bytes = chr(0x11)
            . chr(0x94)
            . chr(0x10)
            . "\x00"
            . pack(
                'N',
                VolcV3Event::SESSION_STARTED->value
            )
            . pack('N', strlen($sessionId))
            . $sessionId
            . pack('N', strlen($payload))
            . $payload
            . 'unexpected';

        $this->expectException(
            ProtocolException::class
        );

        (new VolcV3FrameCodec())->decode($bytes);
    }
}
