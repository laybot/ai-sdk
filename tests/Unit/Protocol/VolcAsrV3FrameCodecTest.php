<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests;

use LayBot\Ai\Enum\VolcAsrV3Compression;
use LayBot\Ai\Enum\VolcAsrV3MessageType;
use LayBot\Ai\Enum\VolcAsrV3Serialization;
use LayBot\Ai\Exception\ProtocolException;
use LayBot\Ai\Protocol\VolcAsrV3\VolcAsrV3FrameCodec;
use PHPUnit\Framework\TestCase;

final class VolcAsrV3FrameCodecTest extends TestCase
{
    public function testEncodesFullRequest(): void
    {
        $codec = new VolcAsrV3FrameCodec();

        $bytes = $codec->encodeFullRequest(
            1,
            [
                'audio' => [
                    'format' => 'pcm',
                ],
                'request' => [
                    'model_name' => 'bigmodel',
                ],
            ]
        );

        self::assertSame(0x11, ord($bytes[0]));
        self::assertSame(0x11, ord($bytes[1]));
        self::assertSame(0x11, ord($bytes[2]));

        self::assertSame(
            1,
            unpack('Nvalue', substr($bytes, 4, 4))[
            'value'
            ]
        );
    }

    public function testEncodesFinalNegativeSequence(): void
    {
        $codec = new VolcAsrV3FrameCodec();

        $bytes = $codec->encodeAudioRequest(
            sequence: 5,
            audio: 'pcm-data',
            last: true
        );

        self::assertSame(0x23, ord($bytes[1]));

        $unsigned = unpack(
            'Nvalue',
            substr($bytes, 4, 4)
        )['value'];

        $signed = $unsigned >= 0x80000000
            ? $unsigned - 0x100000000
            : $unsigned;

        self::assertSame(-5, $signed);
    }

    public function testDecodesServerResponse(): void
    {
        $payload = gzencode(json_encode([
            'result' => [
                [
                    'text' => '你好',
                    'utterances' => [],
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        self::assertNotFalse($payload);

        $bytes = chr(0x11)
            . chr(
                (
                    VolcAsrV3MessageType::SERVER_FULL_RESPONSE
                        ->value
                    << 4
                )
                | 0x03
            )
            . chr(
                (
                    VolcAsrV3Serialization::JSON->value
                    << 4
                )
                | VolcAsrV3Compression::GZIP->value
            )
            . "\x00"
            . pack('N', 0xffffffff)
            . pack('N', strlen($payload))
            . $payload;

        $frame = (new VolcAsrV3FrameCodec())
            ->decode($bytes);

        self::assertTrue($frame->lastPackage);
        self::assertSame(-1, $frame->sequence);
        self::assertSame(
            '你好',
            $frame->jsonPayload()['result'][0]['text']
        );
    }

    public function testRejectsTrailingBytes(): void
    {
        $payload = '{}';

        $bytes = chr(0x11)
            . chr(0x90)
            . chr(0x10)
            . "\x00"
            . pack('N', strlen($payload))
            . $payload
            . 'invalid';

        $this->expectException(
            ProtocolException::class
        );

        (new VolcAsrV3FrameCodec())->decode($bytes);
    }
}
