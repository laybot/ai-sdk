<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\VolcSpeech\Tts;

use LayBot\Ai\Contract\BidirectionalTtsConnectionInterface;
use LayBot\Ai\Contract\BidirectionalTtsListenerInterface;
use LayBot\Ai\Contract\BidirectionalTtsSessionInterface;
use LayBot\Ai\DTO\Tts\BidirectionalTtsRequest;
use LayBot\Ai\DTO\Tts\TtsResult;
use LayBot\Ai\DTO\Tts\TtsStreamEvent;
use LayBot\Ai\Enum\BidirectionalTtsConnectionState;
use LayBot\Ai\Enum\VolcV3Event;
use LayBot\Ai\Enum\VolcV3MessageType;
use LayBot\Ai\Exception\ProtocolException;
use LayBot\Ai\Exception\ProviderException;
use LayBot\Ai\Protocol\VolcTtsV3\VolcV3Frame;
use LayBot\Ai\Protocol\VolcTtsV3\VolcV3FrameCodec;
use LayBot\Request\Contract\WebSocketConnectionInterface;
use LayBot\Request\Contract\WebSocketListenerInterface;
use LayBot\Request\DTO\WebSocketCloseInfo;
use LayBot\Request\DTO\WebSocketOpenInfo;

final class VolcBidirectionalTtsConnection implements
    BidirectionalTtsConnectionInterface,
    WebSocketListenerInterface
{
    private BidirectionalTtsConnectionState $state =
        BidirectionalTtsConnectionState::CONNECTING;

    private ?WebSocketConnectionInterface $native = null;

    private ?VolcBidirectionalTtsSession $activeSession = null;

    private ?string $providerLogId = null;

    private bool $errorEmitted = false;

    private bool $closeEmitted = false;

    public function __construct(
        private readonly string $providerName,
        private readonly string $id,
        private readonly VolcV3FrameCodec $codec,
        private readonly BidirectionalTtsListenerInterface $listener,
        private readonly ?string $defaultModel = null,
    ) {
    }

    /**
     * @internal
     */
    public function attachNative(
        WebSocketConnectionInterface $native
    ): void {
        if (
            $this->native !== null
            && $this->native !== $native
        ) {
            throw new ProtocolException(
                'a different native WebSocket '
                . 'is already attached'
            );
        }

        $this->native = $native;
    }

    public function providerName(): string
    {
        return $this->providerName;
    }

    public function providerLogId(): ?string
    {
        return $this->providerLogId;
    }

    public function connectId(): string
    {
        return $this->id;
    }

    public function state():
    BidirectionalTtsConnectionState {
        return $this->state;
    }

    public function isReady(): bool
    {
        return $this->state
            === BidirectionalTtsConnectionState::READY;
    }

    public function activeSession():
    ?BidirectionalTtsSessionInterface {
        return $this->activeSession;
    }

    public function bufferedBytes(): int
    {
        return $this->native?->bufferedBytes() ?? 0;
    }

    public function startSession(
        array|BidirectionalTtsRequest $request
    ): BidirectionalTtsSessionInterface {
        if (!$this->isReady()) {
            throw new ProtocolException(
                'TTS connection is not ready'
            );
        }

        if (
            $this->activeSession !== null
            && !$this->activeSession->state()->isTerminal()
        ) {
            throw new ProtocolException(
                'only one active TTS Session is allowed per connection'
            );
        }

        $request = $request instanceof
        BidirectionalTtsRequest
            ? $request
            : BidirectionalTtsRequest::fromArray(
                $request
            );

        $request = $request->withDefaultModel(
            $this->defaultModel
        );

        $session = new VolcBidirectionalTtsSession(
            connection: $this,
            request: $request,
            id: $request->effectiveSessionId(),
        );

        $this->activeSession = $session;

        try {
            $session->start();
        } catch (\Throwable $error) {
            $this->activeSession = null;
            throw $error;
        }

        return $session;
    }

    public function finish(): void
    {
        if (
            $this->state
            === BidirectionalTtsConnectionState::CLOSED
            || $this->state
            === BidirectionalTtsConnectionState::FAILED
        ) {
            return;
        }

        if (!$this->isReady()) {
            throw new ProtocolException(
                'TTS connection cannot finish in state '
                . $this->state->value
            );
        }

        if (
            $this->activeSession !== null
            && !$this->activeSession->state()->isTerminal()
        ) {
            throw new ProtocolException(
                'active TTS Session must finish before Connection'
            );
        }

        $this->state =
            BidirectionalTtsConnectionState::FINISHING;

        $this->sendEvent(
            VolcV3Event::FINISH_CONNECTION,
            (object)[]
        );
    }

    public function cancel(
        ?string $reason = null
    ): void {
        if ($this->state->isTerminal()) {
            return;
        }

        $this->activeSession?->failFromConnection(
            new \RuntimeException(
                $reason ?: 'TTS connection cancelled'
            )
        );

        $this->state =
            BidirectionalTtsConnectionState::FAILED;

        $this->native?->cancel(
            $reason ?: 'TTS connection cancelled'
        );
    }

    /**
     * @internal
     */
    public function sendEvent(
        VolcV3Event $event,
        mixed $payload = null,
        ?string $sessionId = null
    ): void {
        if (
            $this->native === null
            || !$this->native->isOpen()
        ) {
            throw new ProtocolException(
                'underlying TTS WebSocket is not open'
            );
        }

        $frame = $this->codec->encodeJsonEvent(
            event: $event,
            payload: $payload,
            sessionId: $sessionId
        );

        $this->native->sendBinary($frame);
    }

    /**
     * @internal
     */
    public function sessionTerminated(
        VolcBidirectionalTtsSession $session
    ): void {
        if ($this->activeSession !== $session) {
            return;
        }

        $this->activeSession = null;

        if (
            $this->state
            === BidirectionalTtsConnectionState::STARTING
        ) {
            return;
        }

        if (!$this->state->isTerminal()) {
            $this->state =
                BidirectionalTtsConnectionState::READY;
        }
    }

    /**
     * @internal
     */
    public function notifySessionStarted(
        VolcBidirectionalTtsSession $session
    ): void {
        $this->listener->onSessionStarted(
            $this,
            $session
        );
    }

    /**
     * @internal
     */
    public function notifyTtsEvent(
        VolcBidirectionalTtsSession $session,
        TtsStreamEvent $event
    ): void {
        $this->listener->onEvent(
            $this,
            $session,
            $event
        );
    }

    /**
     * @internal
     */
    public function notifySessionCompleted(
        VolcBidirectionalTtsSession $session,
        TtsResult $result
    ): void {
        $this->listener->onSessionCompleted(
            $this,
            $session,
            $result
        );
    }

    /**
     * @internal
     */
    public function notifyError(
        \Throwable $error
    ): void {
        if ($this->errorEmitted) {
            return;
        }

        $this->errorEmitted = true;

        try {
            $this->listener->onError(
                $this,
                $error
            );
        } catch (\Throwable) {
        }
    }

    public function onOpen(
        WebSocketConnectionInterface $connection,
        WebSocketOpenInfo $info
    ): void {
        if (
            $this->state
            !== BidirectionalTtsConnectionState::CONNECTING
        ) {
            throw new ProtocolException(
                'unexpected WebSocket open event'
            );
        }

        $this->native = $connection;

        $this->providerLogId =
            $info->headers['x-tt-logid'][0]
            ?? $info->requestId();

        $this->state =
            BidirectionalTtsConnectionState::STARTING;

        $this->sendEvent(
            VolcV3Event::START_CONNECTION,
            (object)[]
        );
    }

    public function onText(
        WebSocketConnectionInterface $connection,
        string $payload
    ): void {
        throw new ProtocolException(
            'Volcengine V3 TTS must return binary WebSocket frames'
        );
    }

    public function onBinary(
        WebSocketConnectionInterface $connection,
        string $payload
    ): void {
        $frame = $this->codec->decode($payload);

        if (
            $frame->messageType
            === VolcV3MessageType::SERVER_ERROR_RESPONSE
        ) {
            throw $this->frameError($frame);
        }

        if ($frame->event === null) {
            throw new ProtocolException(
                'Volcengine TTS frame has no event'
            );
        }

        $event = VolcV3Event::tryFrom(
            $frame->event
        );

        switch ($event) {
            case VolcV3Event::CONNECTION_STARTED:
                $this->handleConnectionStarted($frame);
                return;

            case VolcV3Event::CONNECTION_FAILED:
                throw $this->frameError($frame);

            case VolcV3Event::CONNECTION_FINISHED:
                $this->handleConnectionFinished($connection);
                return;

            default:
                if (
                    $frame->event >= 100
                    && $this->activeSession !== null
                ) {
                    $this->activeSession->handleFrame(
                        $frame
                    );
                    return;
                }

                throw new ProtocolException(
                    'unexpected Volcengine TTS event: '
                    . $frame->event
                );
        }
    }

    public function onPing(
        WebSocketConnectionInterface $connection,
        string $payload
    ): void {
        /*
         * request-sdk 已自动回复 Pong。
         */
    }

    public function onPong(
        WebSocketConnectionInterface $connection,
        string $payload
    ): void {
    }

    public function onBufferFull(
        WebSocketConnectionInterface $connection
    ): void {
        $this->listener->onBufferFull($this);
    }

    public function onBufferDrain(
        WebSocketConnectionInterface $connection
    ): void {
        $this->listener->onBufferDrain($this);
    }

    public function onClose(
        WebSocketConnectionInterface $connection,
        WebSocketCloseInfo $info
    ): void {
        $previous = $this->state;

        $this->state =
            BidirectionalTtsConnectionState::CLOSED;

        if (
            $this->activeSession !== null
            && !$this->activeSession->state()->isTerminal()
        ) {
            $error = new ProtocolException(
                'TTS WebSocket closed before Session terminal event'
            );

            $this->activeSession->failFromConnection(
                $error
            );

            $this->notifyError($error);
        } elseif (
            $previous
            !== BidirectionalTtsConnectionState::FINISHING
            && !$info->clean
            && !$this->errorEmitted
        ) {
            $this->notifyError(
                new ProtocolException(
                    'TTS WebSocket closed unexpectedly: '
                    . $info->reason
                )
            );
        }

        if ($this->closeEmitted) {
            return;
        }

        $this->closeEmitted = true;

        try {
            $this->listener->onClose(
                $this,
                $info
            );
        } catch (\Throwable) {
        }
    }

    public function onError(
        WebSocketConnectionInterface $connection,
        \Throwable $error
    ): void {
        if (!$this->state->isTerminal()) {
            $this->state =
                BidirectionalTtsConnectionState::FAILED;
        }

        $this->activeSession?->failFromConnection(
            $error
        );

        $this->notifyError($error);
    }

    private function handleConnectionStarted(
        VolcV3Frame $frame
    ): void {
        if (
            $this->state
            !== BidirectionalTtsConnectionState::STARTING
        ) {
            throw new ProtocolException(
                'unexpected ConnectionStarted in state '
                . $this->state->value
            );
        }

        $payload = $this->frameJson($frame);

        if (
            isset($payload['code'])
            && !in_array(
                (int)$payload['code'],
                [0, 20_000_000],
                true
            )
        ) {
            throw $this->payloadError($payload);
        }

        $this->state =
            BidirectionalTtsConnectionState::READY;

        $this->listener->onConnectionReady($this);
    }

    private function handleConnectionFinished(
        WebSocketConnectionInterface $connection
    ): void {
        if (
            $this->state
            !== BidirectionalTtsConnectionState::FINISHING
        ) {
            throw new ProtocolException(
                'unexpected ConnectionFinished in state '
                . $this->state->value
            );
        }

        /*
         * 收到供应商 ConnectionFinished 后发起标准
         * WebSocket Close 握手。
         */
        $connection->close(
            1000,
            'connection finished'
        );
    }

    private function frameError(
        VolcV3Frame $frame
    ): ProviderException {
        $payload = [];

        if (
            $frame->serialization->value === 1
            && $frame->payload !== ''
        ) {
            $payload = $frame->jsonPayload();
        }

        return $this->payloadError(
            $payload,
            $frame->errorCode
        );
    }

    private function payloadError(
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
            ($this->activeSession?->audioBytes() ?? 0)
            > 0;

        return new ProviderException(
            message: (string)(
                $payload['message']
                ?? 'Volcengine bidirectional TTS connection failed'
            ),
            provider: $this->providerName,
            providerCode: $code,
            requestId:
            $this->providerLogId
            ?? $this->id,
            retryable:
            $code !== null
            && str_starts_with($code, '55')
            && !$partialOutputReceived,
            partialOutputReceived:
            $partialOutputReceived,
            possiblyCharged:
            $partialOutputReceived,
        );
    }

    /**
     * @return array<string,mixed>
     */
    private function frameJson(
        VolcV3Frame $frame
    ): array {
        if ($frame->payload === '') {
            return [];
        }

        return $frame->jsonPayload();
    }
}
