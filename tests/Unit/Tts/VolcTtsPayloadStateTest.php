<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests\Unit\Tts;

use LayBot\Ai\DTO\Tts\TtsStreamEvent;
use LayBot\Ai\Enum\TtsStreamEventType;
use LayBot\Ai\Exception\ProtocolException;
use LayBot\Ai\Exception\ProviderException;
use LayBot\Ai\Provider\VolcSpeech\Tts\VolcTtsPayloadState;
use LayBot\Request\DTO\ResponseHead;
use LayBot\Request\DTO\StreamResult;
use LayBot\Request\Enum\StreamTermination;
use PHPUnit\Framework\TestCase;

final class VolcTtsPayloadStateTest extends TestCase
{
    public function testConsumesVerifiedSseProtocol(): void
    {
        $events = [];
        $audio = '';

        $state = new VolcTtsPayloadState(
            provider: 'volc-speech',
            clientRequestId: 'client-request-id',
            onEvent: static function (
                TtsStreamEvent $event
            ) use (&$events, &$audio): void {
                $events[] = $event;

                if (
                    $event->type
                    === TtsStreamEventType::AUDIO_CHUNK
                    && $event->audio !== null
                ) {
                    $audio .= $event->audio->audio;
                }
            }
        );

        $state->setResponseHead(new ResponseHead(
            status: 200,
            headers: [
                'x-tt-logid' => [
                    'provider-log-id',
                ],
            ],
            url: 'https://openspeech.bytedance.com'
            . '/api/v3/tts/unidirectional/sse'
        ));

        $state->consume(352, [
            'code' => 0,
            'message' => '',
            'data' => base64_encode('audio-one'),
        ]);

        $state->consume(352, [
            'code' => 0,
            'message' => '',
            'data' => base64_encode('audio-two'),
        ]);

        $state->consume(351, [
            'code' => 0,
            'message' => '',
            'data' => null,
            'sentence' => [
                'phonemes' => [],
                'text' => '你好，这是一段语音合成测试。',
                'words' => [],
                'start_time' => 0,
                'end_time' => 1000,
            ],
        ]);

        $state->consume(152, [
            'code' => 20_000_000,
            'message' => 'OK',
            'data' => null,
            'usage' => [
                'text_words' => 14,
            ],
        ]);

        $result = $state->complete(
            $this->transportResult([
                'x-tt-logid' => [
                    'provider-log-id',
                ],
            ])
        );

        self::assertSame(
            'audio-oneaudio-two',
            $audio
        );

        self::assertSame(
            strlen('audio-oneaudio-two'),
            $result->audioBytes
        );

        self::assertSame(2, $result->audioChunks);
        self::assertSame(14, $result->usage->textWords);
        self::assertTrue($result->completed);
        self::assertFalse($result->cancelled);
        self::assertSame('completed', $result->status);

        self::assertSame(
            'client-request-id',
            $result->clientRequestId
        );

        self::assertSame(
            'provider-log-id',
            $result->providerLogId
        );

        self::assertCount(1, $result->sentences);

        self::assertSame(
            '你好，这是一段语音合成测试。',
            $result->sentences[0]->text
        );

        self::assertSame(
            [
                TtsStreamEventType::START,
                TtsStreamEventType::AUDIO_CHUNK,
                TtsStreamEventType::AUDIO_CHUNK,
                TtsStreamEventType::SENTENCE,
                TtsStreamEventType::USAGE,
                TtsStreamEventType::FINISH,
            ],
            array_map(
                static fn (
                    TtsStreamEvent $event
                ): TtsStreamEventType => $event->type,
                $events
            )
        );
    }

    public function testAudioRawMetadataDoesNotContainBase64(): void
    {
        $receivedEvent = null;

        $encoded = base64_encode(
            'sensitive-audio-binary'
        );

        $state = new VolcTtsPayloadState(
            provider: 'volc-speech',
            clientRequestId: 'request-id',
            onEvent: static function (
                TtsStreamEvent $event
            ) use (&$receivedEvent): void {
                if (
                    $event->type
                    === TtsStreamEventType::AUDIO_CHUNK
                ) {
                    $receivedEvent = $event;
                }
            }
        );

        $state->consume(352, [
            'code' => 0,
            'data' => $encoded,
        ]);

        self::assertInstanceOf(
            TtsStreamEvent::class,
            $receivedEvent
        );

        self::assertNotNull($receivedEvent->audio);

        self::assertSame(
            'sensitive-audio-binary',
            $receivedEvent->audio->audio
        );

        self::assertArrayHasKey(
            'data',
            $receivedEvent->raw
        );

        self::assertSame(
            sprintf(
                '<base64 omitted, length=%d>',
                strlen($encoded)
            ),
            $receivedEvent->raw['data']
        );

        self::assertStringNotContainsString(
            $encoded,
            json_encode(
                $receivedEvent->raw,
                JSON_THROW_ON_ERROR
            )
        );
    }

    public function testInvalidBase64IsRejected(): void
    {
        $state = new VolcTtsPayloadState(
            provider: 'volc-speech',
            clientRequestId: 'request-id',
            onEvent: static function (): void {
            }
        );

        $this->expectException(
            ProtocolException::class
        );

        $this->expectExceptionMessage(
            'invalid Base64 audio'
        );

        $state->consume(352, [
            'code' => 0,
            'data' => '***not-base64***',
        ]);
    }

    public function testEofWithoutTerminalEventIsRejected(): void
    {
        $state = new VolcTtsPayloadState(
            provider: 'volc-speech',
            clientRequestId: 'request-id',
            onEvent: static function (): void {
            }
        );

        $state->consume(352, [
            'code' => 0,
            'data' => base64_encode(
                'partial-audio'
            ),
        ]);

        $this->expectException(
            ProtocolException::class
        );

        $this->expectExceptionMessage(
            'without event 152 or 151'
        );

        $state->complete(
            $this->transportResult()
        );
    }

    public function testSessionFailureCreatesProviderException(): void
    {
        $state = new VolcTtsPayloadState(
            provider: 'volc-speech',
            clientRequestId: 'request-id',
            onEvent: static function (): void {
            }
        );

        try {
            $state->consume(153, [
                'code' => 45_000_000,
                'message' => 'TTS synthesis failed',
            ]);

            self::fail(
                'Expected ProviderException was not thrown'
            );
        } catch (ProviderException $error) {
            self::assertSame(
                'volc-speech',
                $error->provider()
            );

            self::assertSame(
                '45000000',
                $error->providerCode()
            );

            self::assertSame(
                'TTS synthesis failed',
                $error->getMessage()
            );

            self::assertFalse(
                $error->partialOutputReceived()
            );

            self::assertFalse(
                $error->possiblyCharged()
            );
        }
    }

    public function testFailureAfterAudioMarksPartialOutput(): void
    {
        $state = new VolcTtsPayloadState(
            provider: 'volc-speech',
            clientRequestId: 'request-id',
            onEvent: static function (): void {
            }
        );

        $state->consume(352, [
            'code' => 0,
            'data' => base64_encode(
                'partial-audio'
            ),
        ]);

        try {
            $state->consume(153, [
                'code' => 55_000_031,
                'message' => 'service temporarily unavailable',
            ]);

            self::fail(
                'Expected ProviderException was not thrown'
            );
        } catch (ProviderException $error) {
            self::assertTrue(
                $error->partialOutputReceived()
            );

            self::assertTrue(
                $error->possiblyCharged()
            );

            self::assertFalse(
                $error->retryable(),
                'a TTS request with partial audio must not be retried automatically'
            );
        }
    }

    public function testSessionCancelledReturnsCancelledResult(): void
    {
        $events = [];

        $state = new VolcTtsPayloadState(
            provider: 'volc-speech',
            clientRequestId: 'request-id',
            onEvent: static function (
                TtsStreamEvent $event
            ) use (&$events): void {
                $events[] = $event;
            }
        );

        $state->consume(151, [
            'code' => 0,
            'message' => 'cancelled',
        ]);

        $result = $state->complete(
            $this->transportResult()
        );

        self::assertFalse($result->completed);
        self::assertTrue($result->cancelled);
        self::assertSame('cancelled', $result->status);
        self::assertSame(0, $result->audioBytes);
        self::assertSame(0, $result->audioChunks);

        self::assertSame(
            [
                TtsStreamEventType::START,
                TtsStreamEventType::CANCELLED,
            ],
            array_map(
                static fn (
                    TtsStreamEvent $event
                ): TtsStreamEventType => $event->type,
                $events
            )
        );
    }

    /**
     * @param array<string,list<string>> $headers
     */
    private function transportResult(
        array $headers = []
    ): StreamResult {
        return new StreamResult(
            status: 200,
            headers: $headers,
            url: 'https://openspeech.bytedance.com'
            . '/api/v3/tts/unidirectional/sse',
            termination:
            StreamTermination::MESSAGE_COMPLETE,
            bytesReceived: 1024,
            durationMs: 100.0,
        );
    }
}
