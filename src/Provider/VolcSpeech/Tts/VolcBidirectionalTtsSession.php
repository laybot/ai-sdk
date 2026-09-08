<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\VolcSpeech\Tts;

use LayBot\Ai\Contract\BidirectionalTtsSessionInterface;
use LayBot\Ai\DTO\Tts\BidirectionalTtsRequest;
use LayBot\Ai\DTO\Tts\TtsAudioChunk;
use LayBot\Ai\DTO\Tts\TtsResult;
use LayBot\Ai\DTO\Tts\TtsSentence;
use LayBot\Ai\DTO\Tts\TtsStreamEvent;
use LayBot\Ai\DTO\Tts\TtsUsage;
use LayBot\Ai\Enum\BidirectionalTtsSessionState;
use LayBot\Ai\Enum\TtsStreamEventType;
use LayBot\Ai\Enum\VolcV3Event;
use LayBot\Ai\Enum\VolcV3Serialization;
use LayBot\Ai\Exception\ProtocolException;
use LayBot\Ai\Exception\ProviderException;
use LayBot\Ai\Protocol\VolcTtsV3\VolcV3Frame;

final class VolcBidirectionalTtsSession implements
    BidirectionalTtsSessionInterface
{
    private BidirectionalTtsSessionState $state =
        BidirectionalTtsSessionState::NEW;

    private int $eventSequence = 0;
    private int $audioSequence = 0;
    private int $audioBytes = 0;
    private int $audioChunks = 0;

    /** @var list<TtsSentence> */
    private array $sentences = [];

    private TtsUsage $usage;

    private int $startedAt;

    private ?string $providerRequestId = null;

    public function __construct(
        private readonly VolcBidirectionalTtsConnection $connection,
        private readonly BidirectionalTtsRequest $request,
        private readonly string $id,
    ) {
        $this->usage = new TtsUsage();
        $this->startedAt = hrtime(true);
    }

    public function sessionId(): string
    {
        return $this->id;
    }

    public function state():
    BidirectionalTtsSessionState {
        return $this->state;
    }

    public function audioBytes(): int
    {
        return $this->audioBytes;
    }

    public function audioChunks(): int
    {
        return $this->audioChunks;
    }

    /**
     * @internal
     */
    public function start(): void
    {
        if (
            $this->state
            !== BidirectionalTtsSessionState::NEW
        ) {
            throw new ProtocolException(
                'TTS session can only be started once'
            );
        }

        $this->state =
            BidirectionalTtsSessionState::STARTING;

        $this->connection->sendEvent(
            VolcV3Event::START_SESSION,
            $this->request->startSessionPayload(),
            $this->id
        );
    }

    public function appendText(string $text): void
    {
        if (
            $this->state
            !== BidirectionalTtsSessionState::STREAMING
        ) {
            throw new ProtocolException(
                'TTS text can only be appended after SessionStarted'
            );
        }

        if ($text === '') {
            return;
        }

        $this->connection->sendEvent(
            VolcV3Event::TASK_REQUEST,
            $this->request->taskPayload($text),
            $this->id
        );
    }

    public function finish(): void
    {
        if (
            $this->state
            !== BidirectionalTtsSessionState::STREAMING
        ) {
            throw new ProtocolException(
                'TTS session cannot finish in state '
                . $this->state->value
            );
        }

        $this->state =
            BidirectionalTtsSessionState::FINISHING;

        try {
            $this->connection->sendEvent(
                VolcV3Event::FINISH_SESSION,
                (object)[],
                $this->id
            );
        } catch (\Throwable $error) {
            $this->state =
                BidirectionalTtsSessionState::FAILED;

            throw $error;
        }
    }

    public function cancel(
        ?string $reason = null
    ): void {
        if ($this->state->isTerminal()) {
            return;
        }

        if (
            $this->state
            === BidirectionalTtsSessionState::NEW
        ) {
            $this->state =
                BidirectionalTtsSessionState::CANCELLED;

            $this->connection->sessionTerminated($this);
            return;
        }

        $this->state =
            BidirectionalTtsSessionState::CANCELLING;

        try {
            $payload = $reason === null
                ? (object)[]
                : ['reason' => $reason];

            $this->connection->sendEvent(
                VolcV3Event::CANCEL_SESSION,
                $payload,
                $this->id
            );
        } catch (\Throwable $error) {
            $this->state =
                BidirectionalTtsSessionState::FAILED;

            throw $error;
        }
    }

    /**
     * @internal
     */
    public function handleFrame(
        VolcV3Frame $frame
    ): void {
        if ($frame->event === null) {
            throw new ProtocolException(
                'TTS Session frame has no event'
            );
        }

        if (
            $frame->sessionId !== null
            && !hash_equals(
                $this->id,
                $frame->sessionId
            )
        ) {
            throw new ProtocolException(
                'TTS Session ID mismatch'
            );
        }

        $event = VolcV3Event::tryFrom($frame->event);

        if ($event === null) {
            $this->emit(new TtsStreamEvent(
                type: TtsStreamEventType::RAW,
                sequence: ++$this->eventSequence,
                providerEvent: $frame->event,
                clientRequestId: $this->id,
                providerRequestId:
                $this->providerRequestId,
                providerLogId:
                $this->connection->providerLogId(),
                raw: [
                    'payload_bytes' =>
                        strlen($frame->payload),
                ],
            ));

            return;
        }

        switch ($event) {
            case VolcV3Event::SESSION_STARTED:
                $this->handleSessionStarted($frame);
                return;

            case VolcV3Event::TTS_RESPONSE:
                $this->handleAudio($frame);
                return;

            case VolcV3Event::SENTENCE_START:
            case VolcV3Event::SENTENCE_END:
                $this->handleSentence($event, $frame);
                return;

            case VolcV3Event::SESSION_FINISHED:
                $this->handleFinished($frame);
                return;

            case VolcV3Event::SESSION_CANCELLED:
                $this->handleCancelled($frame);
                return;

            case VolcV3Event::SESSION_FAILED:
                $this->handleFailed($frame);
                return;

            default:
                $this->emit(new TtsStreamEvent(
                    type: TtsStreamEventType::RAW,
                    sequence: ++$this->eventSequence,
                    providerEvent: $event->value,
                    clientRequestId: $this->id,
                    providerRequestId:
                    $this->providerRequestId,
                    providerLogId:
                    $this->connection->providerLogId(),
                    raw: $this->safeFrameMetadata($frame),
                ));
        }
    }

    /**
     * @internal
     */
    public function failFromConnection(
        \Throwable $error
    ): void {
        if ($this->state->isTerminal()) {
            return;
        }

        $this->state =
            BidirectionalTtsSessionState::FAILED;

        /*
         * 先解除 Connection 对 Session 的强引用。
         * 即使用户事件回调抛出异常，也不能遗留活动 Session。
         */
        $this->connection->sessionTerminated($this);

        $this->emit(new TtsStreamEvent(
            type: TtsStreamEventType::ERROR,
            sequence: ++$this->eventSequence,
            providerEvent:
            VolcV3Event::SESSION_FAILED->value,
            clientRequestId: $this->id,
            providerRequestId:
            $this->providerRequestId,
            providerLogId:
            $this->connection->providerLogId(),
            error: $error,
        ));
    }

    private function handleSessionStarted(
        VolcV3Frame $frame
    ): void {
        if (
            $this->state
            !== BidirectionalTtsSessionState::STARTING
        ) {
            throw new ProtocolException(
                'unexpected SessionStarted in state '
                . $this->state->value
            );
        }

        $payload = $this->payloadObject($frame);
        $this->captureProviderRequestId($payload);

        $this->assertSuccessPayload(
            $payload,
            VolcV3Event::SESSION_STARTED
        );

        $this->state =
            BidirectionalTtsSessionState::STREAMING;

        $this->emit(new TtsStreamEvent(
            type: TtsStreamEventType::START,
            sequence: ++$this->eventSequence,
            providerEvent:
            VolcV3Event::SESSION_STARTED->value,
            clientRequestId: $this->id,
            providerRequestId:
            $this->providerRequestId,
            providerLogId:
            $this->connection->providerLogId(),
            raw: $payload,
        ));

        $this->connection->notifySessionStarted($this);
    }

    private function handleAudio(
        VolcV3Frame $frame
    ): void {
        if (
            !in_array(
                $this->state,
                [
                    BidirectionalTtsSessionState::STREAMING,
                    BidirectionalTtsSessionState::FINISHING,
                    BidirectionalTtsSessionState::CANCELLING,
                ],
                true
            )
        ) {
            throw new ProtocolException(
                'received TTS audio in state '
                . $this->state->value
            );
        }

        $audio = $this->extractAudio($frame);

        if ($audio === '') {
            throw new ProtocolException(
                'TTSResponse contains empty audio'
            );
        }

        $chunk = new TtsAudioChunk(
            sequence: ++$this->audioSequence,
            audio: $audio,
            final: false,
            metadata: [
                'provider_event' =>
                    VolcV3Event::TTS_RESPONSE->value,
                'serialization' =>
                    $frame->serialization->value,
                'compression' =>
                    $frame->compression->value,
            ]
        );

        $this->audioBytes += $chunk->bytes();
        $this->audioChunks++;

        $this->emit(new TtsStreamEvent(
            type: TtsStreamEventType::AUDIO_CHUNK,
            sequence: ++$this->eventSequence,
            providerEvent:
            VolcV3Event::TTS_RESPONSE->value,
            audio: $chunk,
            clientRequestId: $this->id,
            providerRequestId:
            $this->providerRequestId,
            providerLogId:
            $this->connection->providerLogId(),
            raw: [
                'audio_bytes' => $chunk->bytes(),
            ],
        ));
    }

    private function handleSentence(
        VolcV3Event $event,
        VolcV3Frame $frame
    ): void {
        $payload = $this->payloadObject($frame);

        $sentenceData = is_array(
            $payload['sentence'] ?? null
        )
            ? $payload['sentence']
            : $payload;

        $sentence = TtsSentence::fromArray(
            $sentenceData
        );

        if ($event === VolcV3Event::SENTENCE_END) {
            $this->sentences[] = $sentence;
        }

        $this->emit(new TtsStreamEvent(
            type: TtsStreamEventType::SENTENCE,
            sequence: ++$this->eventSequence,
            providerEvent: $event->value,
            sentence: $sentence,
            clientRequestId: $this->id,
            providerRequestId:
            $this->providerRequestId,
            providerLogId:
            $this->connection->providerLogId(),
            raw: $payload,
        ));
    }


    private function handleFinished(
        VolcV3Frame $frame
    ): void {
        if (
            !in_array(
                $this->state,
                [
                    BidirectionalTtsSessionState::STREAMING,
                    BidirectionalTtsSessionState::FINISHING,
                ],
                true
            )
        ) {
            throw new ProtocolException(
                'unexpected SessionFinished in state '
                . $this->state->value
            );
        }

        $payload = $this->payloadObject($frame);
        $this->captureProviderRequestId($payload);

        $this->assertFinishedPayload($payload);

        $this->usage = is_array(
            $payload['usage'] ?? null
        )
            ? TtsUsage::fromArray($payload['usage'])
            : new TtsUsage();

        $this->state =
            BidirectionalTtsSessionState::FINISHED;

        $this->emit(new TtsStreamEvent(
            type: TtsStreamEventType::USAGE,
            sequence: ++$this->eventSequence,
            providerEvent:
            VolcV3Event::SESSION_FINISHED->value,
            usage: $this->usage,
            clientRequestId: $this->id,
            providerRequestId:
            $this->providerRequestId,
            providerLogId:
            $this->connection->providerLogId(),
            raw: $payload,
        ));

        $this->emit(new TtsStreamEvent(
            type: TtsStreamEventType::FINISH,
            sequence: ++$this->eventSequence,
            providerEvent:
            VolcV3Event::SESSION_FINISHED->value,
            usage: $this->usage,
            clientRequestId: $this->id,
            providerRequestId:
            $this->providerRequestId,
            providerLogId:
            $this->connection->providerLogId(),
            raw: $payload,
        ));

        $result = $this->result(
            status: 'completed',
            completed: true,
            cancelled: false,
            payload: $payload
        );

        $this->connection->sessionTerminated($this);
        $this->connection->notifySessionCompleted(
            $this,
            $result
        );
    }

    private function handleCancelled(
        VolcV3Frame $frame
    ): void {
        $payload = $this->payloadObject($frame);

        $this->state =
            BidirectionalTtsSessionState::CANCELLED;

        $this->emit(new TtsStreamEvent(
            type: TtsStreamEventType::CANCELLED,
            sequence: ++$this->eventSequence,
            providerEvent:
            VolcV3Event::SESSION_CANCELLED->value,
            clientRequestId: $this->id,
            providerRequestId:
            $this->providerRequestId,
            providerLogId:
            $this->connection->providerLogId(),
            raw: $payload,
        ));

        $result = $this->result(
            status: 'cancelled',
            completed: false,
            cancelled: true,
            payload: $payload
        );

        $this->connection->sessionTerminated($this);
        $this->connection->notifySessionCompleted(
            $this,
            $result
        );
    }

    private function handleFailed(
        VolcV3Frame $frame
    ): void {
        if ($this->state->isTerminal()) {
            return;
        }

        $payload = $this->payloadObject($frame);
        $this->captureProviderRequestId($payload);

        $this->state =
            BidirectionalTtsSessionState::FAILED;

        $error = $this->providerError(
            $payload,
            $frame->errorCode
        );

        $this->emit(new TtsStreamEvent(
            type: TtsStreamEventType::ERROR,
            sequence: ++$this->eventSequence,
            providerEvent:
            VolcV3Event::SESSION_FAILED->value,
            clientRequestId: $this->id,
            providerRequestId:
            $this->providerRequestId,
            providerLogId:
            $this->connection->providerLogId(),
            raw: $payload,
            error: $error,
        ));

        $result = $this->result(
            status: 'failed',
            completed: false,
            cancelled: false,
            payload: [
                ...$payload,
                '_error' => [
                    'message' => $error->getMessage(),
                    'provider_code' =>
                        $error->providerCode(),
                ],
            ]
        );

        /*
         * 释放当前 Session，使健康 Connection 可创建下一个 Session。
         */
        $this->connection->sessionTerminated($this);

        /*
         * Session 失败通过 Session 事件和完成结果通知。
         * 不调用 Connection onError，不向 WebSocket 回调边界抛出。
         */
        $this->connection->notifySessionCompleted(
            $this,
            $result
        );
    }


    private function extractAudio(
        VolcV3Frame $frame
    ): string {
        if (
            $frame->serialization
            === VolcV3Serialization::NONE
        ) {
            return $frame->payload;
        }

        $payload = $frame->jsonPayload();
        $this->captureProviderRequestId($payload);

        $data = $payload['data'] ?? null;

        if (!is_string($data) || $data === '') {
            throw new ProtocolException(
                'JSON TTSResponse has no audio data'
            );
        }

        $audio = base64_decode($data, true);

        if ($audio === false) {
            throw new ProtocolException(
                'JSON TTSResponse contains invalid Base64'
            );
        }

        return $audio;
    }

    /**
     * @return array<string,mixed>
     */
    private function payloadObject(
        VolcV3Frame $frame
    ): array {
        if ($frame->payload === '') {
            return [];
        }

        if (
            $frame->serialization
            !== VolcV3Serialization::JSON
        ) {
            throw new ProtocolException(
                'expected JSON Volc V3 payload'
            );
        }

        return $frame->jsonPayload();
    }

    private function assertSuccessPayload(
        array $payload,
        VolcV3Event $event
    ): void {
        if (!array_key_exists('code', $payload)) {
            return;
        }

        $code = (int)$payload['code'];

        if (
            $code !== 0
            && $code !== 20_000_000
        ) {
            throw $this->providerError($payload);
        }
    }

    private function assertFinishedPayload(
        array $payload
    ): void {
        if (!array_key_exists('code', $payload)) {
            return;
        }

        if ((int)$payload['code'] !== 20_000_000) {
            throw $this->providerError($payload);
        }
    }

    private function captureProviderRequestId(
        array $payload
    ): void {
        foreach (['reqid', 'request_id', 'id'] as $key) {
            if (
                is_string($payload[$key] ?? null)
                && $payload[$key] !== ''
            ) {
                $this->providerRequestId =
                    $payload[$key];
                return;
            }
        }
    }

    private function providerError(
        array $payload,
        ?int $frameErrorCode = null
    ): ProviderException {
        $code = $frameErrorCode !== null
            ? (string)$frameErrorCode
            : (
            isset($payload['code'])
                ? (string)$payload['code']
                : null
            );

        $partialOutputReceived =
            $this->audioBytes > 0;

        return new ProviderException(
            message: (string)(
                $payload['message']
                ?? 'Volcengine bidirectional TTS failed'
            ),
            provider: $this->connection->providerName(),
            providerCode: $code,
            requestId:
            $this->providerRequestId
            ?? $this->connection->providerLogId()
            ?? $this->id,
            retryable:
            $code !== null
            && str_starts_with($code, '55')
            && !$partialOutputReceived,
            partialOutputReceived:
            $partialOutputReceived,
            possiblyCharged:
            $partialOutputReceived
            || $this->providerRequestId !== null,
        );
    }

    private function result(
        string $status,
        bool $completed,
        bool $cancelled,
        array $payload
    ): TtsResult {
        return new TtsResult(
            provider: $this->connection->providerName(),
            status: $status,
            clientRequestId: $this->id,
            providerRequestId:
            $this->providerRequestId,
            providerLogId:
            $this->connection->providerLogId(),
            usage: $this->usage,
            audioBytes: $this->audioBytes,
            audioChunks: $this->audioChunks,
            durationMs:
            (hrtime(true) - $this->startedAt)
            / 1_000_000,
            completed: $completed,
            cancelled: $cancelled,
            sentences: $this->sentences,
            rawMetadata: [
                'terminal_payload' => $payload,
            ],
        );
    }

    private function emit(
        TtsStreamEvent $event
    ): void {
        $this->connection->notifyTtsEvent(
            $this,
            $event
        );
    }

    private function safeFrameMetadata(
        VolcV3Frame $frame
    ): array {
        return [
            'message_type' =>
                $frame->messageType->value,
            'event' => $frame->event,
            'serialization' =>
                $frame->serialization->value,
            'compression' =>
                $frame->compression->value,
            'payload_bytes' =>
                strlen($frame->payload),
        ];
    }
}
