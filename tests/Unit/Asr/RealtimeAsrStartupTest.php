<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests\Unit\Asr;

use LayBot\Ai\Contract\RealtimeAsrSessionInterface;
use LayBot\Ai\DTO\Asr\AsrAudioConfig;
use LayBot\Ai\DTO\Asr\RealtimeAsrRequest;
use LayBot\Ai\Enum\RealtimeAsrEndpoint;
use LayBot\Ai\Enum\RealtimeAsrSessionState;
use LayBot\Ai\Enum\VolcAsrV3Compression;
use LayBot\Ai\Enum\VolcAsrV3MessageType;
use LayBot\Ai\Enum\VolcAsrV3Serialization;
use LayBot\Ai\Protocol\VolcAsrV3\VolcAsrV3FrameCodec;
use LayBot\Ai\Provider\VolcSpeech\Asr\RealtimeAsrListener;
use LayBot\Ai\Provider\VolcSpeech\Asr\VolcRealtimeAsrSession;
use LayBot\Ai\Tests\Unit\Support\FakeWebSocketConnection;
use LayBot\Request\DTO\WebSocketOpenInfo;
use PHPUnit\Framework\TestCase;

final class RealtimeAsrStartupTest extends TestCase
{
    public function testWaitsForServerResponseBeforeReady(): void
    {
        $listener = new class extends RealtimeAsrListener {
            public bool $ready = false;
            public int $resultCount = 0;

            public function onReady(
                RealtimeAsrSessionInterface $session
            ): void {
                $this->ready = true;
            }

            public function onResult(
                RealtimeAsrSessionInterface $session,
                \LayBot\Ai\DTO\Asr\RealtimeAsrResult $result
            ): void {
                $this->resultCount++;
            }
        };

        $request = new RealtimeAsrRequest(
            endpoint: RealtimeAsrEndpoint::ASYNC,
            resourceId:
            'volc.seedasr.sauc.duration',
            audio: new AsrAudioConfig(
                format: 'pcm',
                codec: 'raw',
                sampleRate: 16000,
                bits: 16,
                channels: 1,
            ),
        );

        $session = new VolcRealtimeAsrSession(
            providerName: 'volc-speech',
            id: 'request-1',
            request: $request,
            codec: new VolcAsrV3FrameCodec(),
            listener: $listener,
        );

        $connection = new FakeWebSocketConnection();

        $session->attachNative($connection);

        $session->onOpen(
            $connection,
            new WebSocketOpenInfo(
                status: 101,
                headers: [],
                url: 'wss://openspeech.bytedance.com'
                . '/api/v3/sauc/bigmodel_async'
            )
        );

        /*
         * WebSocket打开后只发送Full Request，
         * 尚未收到服务端响应，因此不能发送音频。
         */
        self::assertFalse($listener->ready);

        self::assertSame(
            RealtimeAsrSessionState::STARTING,
            $session->state()
        );

        self::assertCount(
            1,
            $connection->binaryFrames
        );

        /*
         * 模拟服务端对Full Request的成功确认帧。
         * 该帧没有result，不应触发onResult。
         */
        $session->onBinary(
            $connection,
            $this->serverResponse([
                'code' => 0,
            ])
        );

        self::assertTrue($listener->ready);

        self::assertSame(
            RealtimeAsrSessionState::STREAMING,
            $session->state()
        );

        self::assertSame(
            0,
            $listener->resultCount
        );

        $session->sendAudio(
            str_repeat("\x00", 3200)
        );

        self::assertCount(
            2,
            $connection->binaryFrames
        );
    }

    public function testReadyCallbackCanImmediatelySendAudio(): void
    {
        $connection = new FakeWebSocketConnection();

        $listener = new class
            extends RealtimeAsrListener {
            public bool $ready = false;

            public function onReady(
                RealtimeAsrSessionInterface $session
            ): void {
                $this->ready = true;

                $session->sendAudio(
                    str_repeat("\x00", 3200)
                );
            }
        };

        $request = new RealtimeAsrRequest(
            endpoint: RealtimeAsrEndpoint::NOSTREAM,
            resourceId:
            'volc.seedasr.sauc.duration',
            audio: new AsrAudioConfig(
                format: 'pcm',
                codec: 'raw',
                sampleRate: 16000,
                bits: 16,
                channels: 1,
            ),
        );

        $session = new VolcRealtimeAsrSession(
            providerName: 'volc-speech',
            id: 'request-2',
            request: $request,
            codec: new VolcAsrV3FrameCodec(),
            listener: $listener,
        );

        $session->attachNative($connection);

        $session->onOpen(
            $connection,
            new WebSocketOpenInfo(
                status: 101,
                headers: [],
                url: 'wss://openspeech.bytedance.com'
                . '/api/v3/sauc/bigmodel_nostream'
            )
        );

        self::assertCount(
            1,
            $connection->binaryFrames
        );

        $session->onBinary(
            $connection,
            $this->serverResponse([
                'code' => 0,
            ])
        );

        self::assertTrue($listener->ready);

        /*
         * 第一帧是Full Request；
         * 第二帧由onReady立即发送。
         */
        self::assertCount(
            2,
            $connection->binaryFrames
        );
    }

    /**
     * 构造SAUC服务端Full Response帧。
     *
     * @param array<string,mixed> $payload
     */
    private function serverResponse(
        array $payload,
        int $sequence = 1,
        bool $last = false
    ): string {
        $json = json_encode(
            $payload,
            JSON_THROW_ON_ERROR
            | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
        );

        $compressed = gzencode($json);

        self::assertNotFalse($compressed);

        $flags = $last
            ? 0x03
            : 0x01;

        $wireSequence = $last
            ? -abs($sequence)
            : abs($sequence);

        return chr(0x11)
            . chr(
                (
                    VolcAsrV3MessageType::SERVER_FULL_RESPONSE
                        ->value
                    << 4
                )
                | $flags
            )
            . chr(
                (
                    VolcAsrV3Serialization::JSON->value
                    << 4
                )
                | VolcAsrV3Compression::GZIP->value
            )
            . "\x00"
            . pack(
                'N',
                $wireSequence & 0xffffffff
            )
            . pack('N', strlen($compressed))
            . $compressed;
    }
}
