<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\VolcSpeech\Tts;

use LayBot\Ai\DTO\Tts\TtsAudioChunk;
use LayBot\Ai\DTO\Tts\TtsResult;
use LayBot\Ai\DTO\Tts\TtsSentence;
use LayBot\Ai\DTO\Tts\TtsStreamEvent;
use LayBot\Ai\DTO\Tts\TtsUsage;
use LayBot\Ai\Enum\TtsStreamEventType;
use LayBot\Ai\Exception\ProtocolException;
use LayBot\Ai\Exception\ProviderException;
use LayBot\Request\DTO\ResponseHead;
use LayBot\Request\DTO\StreamResult;

final class VolcTtsPayloadState
{
    public const EVENT_SESSION_CANCELLED = 151;
    public const EVENT_SESSION_FINISHED = 152;
    public const EVENT_SESSION_FAILED = 153;

    public const EVENT_SENTENCE_START = 350;
    public const EVENT_SENTENCE_END = 351;
    public const EVENT_AUDIO = 352;

    private int $sequence = 0;

    private int $audioSequence = 0;

    private bool $started = false;

    private bool $finished = false;

    private bool $terminalReceived = false;

    private bool $cancelled = false;

    private int $audioBytes = 0;

    private int $audioChunks = 0;

    private TtsUsage $usage;

    /** @var list<TtsSentence> */
    private array $sentences = [];

    private ?string $providerRequestId = null;

    private ?string $providerLogId = null;

    private int $startedAt;

    /** @var array<string,mixed> */
    private array $terminalPayload = [];

    /** @var \Closure(TtsStreamEvent):void */
    private \Closure $onEvent;

    public function __construct(
        private readonly string $provider,
        private readonly string $clientRequestId,
        callable $onEvent,
    ) {
        $this->usage = new TtsUsage();
        $this->startedAt = hrtime(true);
        $this->onEvent = \Closure::fromCallable($onEvent);
    }

    public function setResponseHead(
        ResponseHead $head
    ): void {
        $this->providerLogId =
            $head->headerLine('X-Tt-Logid')
                ?: $this->providerLogId;

        /*
         * X-Api-Request-Id 可能是客户端传入值，
         * 不将其覆盖到 providerRequestId。
         */
    }

    public function start(): void
    {
        if ($this->started) {
            return;
        }

        $this->started = true;

        $this->emit(new TtsStreamEvent(
            type: TtsStreamEventType::START,
            sequence: ++$this->sequence,
            providerEvent: 0,
            clientRequestId: $this->clientRequestId,
            providerRequestId: $this->providerRequestId,
            providerLogId: $this->providerLogId,
        ));
    }

    /**
     * 消费已经完成传输层解析的供应商事件。
     *
     * @param array<string,mixed> $payload
     */
    public function consume(
        int $providerEvent,
        array $payload
    ): void {
        if ($this->finished) {
            throw new ProtocolException(
                'received TTS event after completion'
            );
        }

        if ($this->terminalReceived) {
            throw new ProtocolException(
                'received TTS event after terminal event'
            );
        }

        $this->start();
        $this->captureIds($payload);

        $code = isset($payload['code'])
            ? (int)$payload['code']
            : 0;

        if (
            $providerEvent !== self::EVENT_SESSION_FINISHED
            && $providerEvent !== self::EVENT_SESSION_CANCELLED
            && $code !== 0
        ) {
            throw $this->providerError(
                $payload,
                $providerEvent
            );
        }

        switch ($providerEvent) {
            case self::EVENT_AUDIO:
                $this->consumeAudio($payload);
                return;

            case self::EVENT_SENTENCE_START:
            case self::EVENT_SENTENCE_END:
                $this->consumeSentence(
                    $providerEvent,
                    $payload
                );
                return;

            case self::EVENT_SESSION_FINISHED:
                if ($code !== 20_000_000) {
                    throw $this->providerError(
                        $payload,
                        $providerEvent
                    );
                }

                $this->usage = is_array(
                    $payload['usage'] ?? null
                )
                    ? TtsUsage::fromArray($payload['usage'])
                    : new TtsUsage();

                $this->terminalReceived = true;
                $this->terminalPayload = $payload;

                $this->emit(new TtsStreamEvent(
                    type: TtsStreamEventType::USAGE,
                    sequence: ++$this->sequence,
                    providerEvent: $providerEvent,
                    usage: $this->usage,
                    clientRequestId:
                    $this->clientRequestId,
                    providerRequestId:
                    $this->providerRequestId,
                    providerLogId:
                    $this->providerLogId,
                    raw: $payload,
                ));
                return;

            case self::EVENT_SESSION_CANCELLED:
                $this->terminalReceived = true;
                $this->cancelled = true;
                $this->terminalPayload = $payload;

                $this->emit(new TtsStreamEvent(
                    type: TtsStreamEventType::CANCELLED,
                    sequence: ++$this->sequence,
                    providerEvent: $providerEvent,
                    clientRequestId:
                    $this->clientRequestId,
                    providerRequestId:
                    $this->providerRequestId,
                    providerLogId:
                    $this->providerLogId,
                    raw: $payload,
                ));
                return;

            case self::EVENT_SESSION_FAILED:
                throw $this->providerError(
                    $payload,
                    $providerEvent
                );

            default:
                $this->emit(new TtsStreamEvent(
                    type: TtsStreamEventType::RAW,
                    sequence: ++$this->sequence,
                    providerEvent: $providerEvent,
                    clientRequestId:
                    $this->clientRequestId,
                    providerRequestId:
                    $this->providerRequestId,
                    providerLogId:
                    $this->providerLogId,
                    raw: $payload,
                ));
        }
    }

    public function complete(
        StreamResult $transport
    ): TtsResult {
        if ($this->finished) {
            throw new ProtocolException(
                'TTS completion emitted more than once'
            );
        }

        $this->setResponseHead($transport->head());

        if (!$this->terminalReceived) {
            throw new ProtocolException(
                'TTS stream ended without event 152 or 151'
            );
        }

        $this->finished = true;
        $this->start();

        $type = $this->cancelled
            ? TtsStreamEventType::CANCELLED
            : TtsStreamEventType::FINISH;

        /*
         * CANCELLED 已在事件151时通知过，避免重复。
         */
        if (!$this->cancelled) {
            $this->emit(new TtsStreamEvent(
                type: $type,
                sequence: ++$this->sequence,
                providerEvent:
                self::EVENT_SESSION_FINISHED,
                usage: $this->usage,
                clientRequestId:
                $this->clientRequestId,
                providerRequestId:
                $this->providerRequestId,
                providerLogId:
                $this->providerLogId,
                raw: $this->terminalPayload,
            ));
        }

        return new TtsResult(
            provider: $this->provider,
            status: $this->cancelled
                ? 'cancelled'
                : 'completed',
            clientRequestId: $this->clientRequestId,
            providerRequestId:
            $this->providerRequestId,
            providerLogId: $this->providerLogId,
            usage: $this->usage,
            audioBytes: $this->audioBytes,
            audioChunks: $this->audioChunks,
            durationMs: $this->elapsedMs(),
            completed: !$this->cancelled,
            cancelled: $this->cancelled,
            sentences: $this->sentences,
            rawMetadata: [
                'terminal_payload' =>
                    $this->terminalPayload,
                'transport' => [
                    'status' => $transport->status,
                    'termination' =>
                        $transport->termination->value,
                    'bytes_received' =>
                        $transport->bytesReceived,
                    'duration_ms' =>
                        $transport->durationMs,
                ],
            ],
        );
    }

    public function emitError(\Throwable $error): void
    {
        if ($this->finished) {
            return;
        }

        $this->emit(new TtsStreamEvent(
            type: TtsStreamEventType::ERROR,
            sequence: ++$this->sequence,
            providerEvent:
            self::EVENT_SESSION_FAILED,
            clientRequestId: $this->clientRequestId,
            providerRequestId: $this->providerRequestId,
            providerLogId: $this->providerLogId,
            error: $error,
        ));
    }

    public function receivedAudio(): bool
    {
        return $this->audioBytes > 0;
    }

    public function finished(): bool
    {
        return $this->finished;
    }

    private function consumeAudio(array $payload): void
    {
        $encoded = $payload['data'] ?? null;

        if (!is_string($encoded) || $encoded === '') {
            throw new ProtocolException(
                'TTS event 352 has no Base64 audio data'
            );
        }

        $audio = base64_decode($encoded, true);

        if ($audio === false || $audio === '') {
            throw new ProtocolException(
                'TTS event 352 contains invalid Base64 audio'
            );
        }

        $chunk = new TtsAudioChunk(
            sequence: ++$this->audioSequence,
            audio: $audio,
            final: false,
            metadata: [
                'provider_event' => self::EVENT_AUDIO,
            ],
        );

        $this->audioBytes += $chunk->bytes();
        $this->audioChunks++;

        $this->emit(new TtsStreamEvent(
            type: TtsStreamEventType::AUDIO_CHUNK,
            sequence: ++$this->sequence,
            providerEvent: self::EVENT_AUDIO,
            audio: $chunk,
            clientRequestId: $this->clientRequestId,
            providerRequestId: $this->providerRequestId,
            providerLogId: $this->providerLogId,
            raw: $this->withoutAudioData($payload),
        ));
    }

    private function consumeSentence(
        int $providerEvent,
        array $payload
    ): void {
        $sentencePayload = $payload['sentence'] ?? null;

        if (!is_array($sentencePayload)) {
            throw new ProtocolException(
                "TTS event {$providerEvent} has no sentence object"
            );
        }

        $sentence = TtsSentence::fromArray(
            $sentencePayload
        );

        /*
         * 350 是句子开始实时通知；
         * 351 才是稳定的句子结束结果。
         */
        if (
            $providerEvent
            === self::EVENT_SENTENCE_END
        ) {
            $this->sentences[] = $sentence;
        }

        $this->emit(new TtsStreamEvent(
            type: TtsStreamEventType::SENTENCE,
            sequence: ++$this->sequence,
            providerEvent: $providerEvent,
            sentence: $sentence,
            clientRequestId: $this->clientRequestId,
            providerRequestId:
            $this->providerRequestId,
            providerLogId: $this->providerLogId,
            raw: $payload,
        ));
    }


    private function captureIds(array $payload): void
    {
        foreach (['reqid', 'request_id', 'id'] as $key) {
            if (
                is_string($payload[$key] ?? null)
                && $payload[$key] !== ''
            ) {
                $this->providerRequestId =
                    $payload[$key];

                break;
            }
        }
    }

    private function providerError(
        array $payload,
        int $providerEvent
    ): ProviderException {
        $code = isset($payload['code'])
            ? (string)$payload['code']
            : null;

        $message = (string)(
            $payload['message']
            ?? 'Volcengine TTS request failed'
        );

        $partialOutputReceived =
            $this->audioBytes > 0;

        return new ProviderException(
            message: $message,
            provider: $this->provider,
            providerCode: $code,
            requestId:
            $this->providerRequestId
            ?? $this->providerLogId
            ?? $this->clientRequestId,
            retryable:
            $this->isRetryableCode($code)
            && !$partialOutputReceived,
            partialOutputReceived:
            $partialOutputReceived,
            possiblyCharged:
            $partialOutputReceived
            || $this->providerRequestId !== null,
        );
    }

    private function isRetryableCode(
        ?string $code
    ): bool {
        if ($code === null) {
            return false;
        }

        return str_starts_with($code, '55')
            || $code === '55000031';
    }

    private function withoutAudioData(array $payload): array
    {
        if (is_string($payload['data'] ?? null)) {
            $payload['data'] = sprintf(
                '<base64 omitted, length=%d>',
                strlen($payload['data'])
            );
        }

        return $payload;
    }

    private function emit(
        TtsStreamEvent $event
    ): void {
        ($this->onEvent)($event);
    }

    private function elapsedMs(): float
    {
        return (hrtime(true) - $this->startedAt)
            / 1_000_000;
    }
}
