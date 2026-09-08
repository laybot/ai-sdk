<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\VolcSpeech\Asr;

use LayBot\Ai\Contract\RealtimeAsrListenerInterface;
use LayBot\Ai\Contract\RealtimeAsrSessionInterface;
use LayBot\Ai\DTO\Asr\AsrUtterance;
use LayBot\Ai\DTO\Asr\RealtimeAsrRequest;
use LayBot\Ai\DTO\Asr\RealtimeAsrResult;
use LayBot\Ai\Enum\RealtimeAsrSessionState;
use LayBot\Ai\Enum\VolcAsrV3MessageType;
use LayBot\Ai\Exception\ProtocolException;
use LayBot\Ai\Exception\ProviderException;
use LayBot\Ai\Protocol\VolcAsrV3\VolcAsrV3Frame;
use LayBot\Ai\Protocol\VolcAsrV3\VolcAsrV3FrameCodec;
use LayBot\Request\Contract\WebSocketConnectionInterface;
use LayBot\Request\Contract\WebSocketListenerInterface;
use LayBot\Request\DTO\WebSocketCloseInfo;
use LayBot\Request\DTO\WebSocketOpenInfo;

final class VolcRealtimeAsrSession implements
    RealtimeAsrSessionInterface,
    WebSocketListenerInterface
{
    private RealtimeAsrSessionState $state =
        RealtimeAsrSessionState::CONNECTING;

    private ?WebSocketConnectionInterface $native = null;

    private int $nextSequence = 1;

    private bool $lastAudioSent = false;
    private bool $initialRequestSent = false;
    private bool $resultReceived = false;
    private bool $readyEmitted = false;
    private bool $completeEmitted = false;
    private bool $errorEmitted = false;
    private bool $closeEmitted = false;
    private bool $cancelledEmitted = false;

    private ?string $cancelReason = null;
    private ?string $providerLogId = null;

    public function __construct(
        private readonly string $providerName,
        private readonly string $id,
        private readonly RealtimeAsrRequest $request,
        private readonly VolcAsrV3FrameCodec $codec,
        private readonly RealtimeAsrListenerInterface $listener,
    ) {
    }

    public function attachNative(
        WebSocketConnectionInterface $connection
    ): void {
        $this->native ??= $connection;
    }

    public function requestId(): string
    {
        return $this->id;
    }

    public function state(): RealtimeAsrSessionState
    {
        return $this->state;
    }

    public function bufferedBytes(): int
    {
        return $this->native?->bufferedBytes() ?? 0;
    }

    public function sendAudio(
        string $audio,
        bool $last = false
    ): void {
        if (
            $this->state
            !== RealtimeAsrSessionState::STREAMING
        ) {
            throw new ProtocolException(
                'ASR audio can only be sent in streaming state'
            );
        }

        if ($this->lastAudioSent) {
            throw new ProtocolException(
                'ASR final audio package was already sent'
            );
        }

        if ($audio === '' && !$last) {
            return;
        }

        $sequence = $this->nextSequence;

        $frame = $this->codec->encodeAudioRequest(
            sequence: $sequence,
            audio: $audio,
            last: $last
        );

        $this->sendBinary($frame);

        if ($last) {
            $this->lastAudioSent = true;
            $this->state =
                RealtimeAsrSessionState::FINISHING;
            return;
        }

        $this->nextSequence++;
    }

    public function finish(
        string $finalAudio = ''
    ): void {
        if ($this->lastAudioSent) {
            return;
        }

        $this->sendAudio(
            $finalAudio,
            true
        );
    }

    public function cancel(
        ?string $reason = null
    ): void {
        if ($this->state->terminal()) {
            return;
        }

        $this->cancelReason =
            $reason ?: 'ASR session cancelled';

        $this->state =
            RealtimeAsrSessionState::CANCELLED;

        $this->emitCancelled();

        $this->native?->cancel(
            $this->cancelReason
        );
    }

    public function onOpen(
        WebSocketConnectionInterface $connection,
        WebSocketOpenInfo $info
    ): void {
        if (
            $this->state
            !== RealtimeAsrSessionState::CONNECTING
        ) {
            throw new ProtocolException(
                'unexpected ASR WebSocket open event'
            );
        }

        $this->native = $connection;
        $this->providerLogId =
            $info->headers['x-tt-logid'][0]
            ?? $info->requestId();

        $this->state =
            RealtimeAsrSessionState::STARTING;

        $frame = $this->codec->encodeFullRequest(
            sequence: $this->nextSequence,
            payload: $this->request->toPayload()
        );

        $this->nextSequence++;
        $this->sendBinary($frame);

        /*
         * 官方SAUC协议流程：
         *
         * 1. 建立WebSocket；
         * 2. 发送Full Client Request；
         * 3. 等待服务端首帧确认；
         * 4. 再进入STREAMING并允许发送音频。
         */
        $this->initialRequestSent = true;

    }

    public function onText(
        WebSocketConnectionInterface $connection,
        string $payload
    ): void {
        $this->fail(new ProtocolException(
            'Volcengine SAUC must return binary frames'
        ));
    }

    public function onBinary(
        WebSocketConnectionInterface $connection,
        string $payload
    ): void {
        try {
            $frame = $this->codec->decode($payload);

            if (
                $frame->messageType
                === VolcAsrV3MessageType::SERVER_ERROR_RESPONSE
                || $frame->code !== 0
            ) {
                throw $this->providerError($frame);
            }

            $payloadObject = $frame->payload === ''
                ? []
                : $frame->jsonPayload();

            $payloadCode = isset($payloadObject['code'])
                ? (int)$payloadObject['code']
                : 0;

            if ($payloadCode !== 0) {
                throw $this->providerError(
                    $frame,
                    $payloadObject
                );
            }

            $result = $this->mapResult(
                $frame,
                $payloadObject
            );

            /*
             * Full Request之后收到的第一个成功服务端响应，
             * 表示初始化阶段已经完成，现在才允许业务发送音频。
             *
             * onReady回调可直接调用sendAudio()。
             */
            if (
                $this->state
                === RealtimeAsrSessionState::STARTING
            ) {
                $this->state =
                    RealtimeAsrSessionState::STREAMING;

                $this->emitReady();
            }

            /*
             * 初始化确认帧可能不包含result。
             * 只有实际识别结果或最后一包才通知onResult，
             * 避免业务收到一个无意义的空结果。
             */
            $hasRecognitionResult =
                $this->hasRecognitionResult(
                    $payloadObject
                );

            if (
                $hasRecognitionResult
                || $result->lastPackage
            ) {
                $this->resultReceived = true;

                $this->listener->onResult(
                    $this,
                    $result
                );
            }

            if (!$result->lastPackage) {
                return;
            }

            $this->state =
                RealtimeAsrSessionState::COMPLETED;

            $this->emitComplete($result);

            if ($connection->isOpen()) {
                $connection->close(
                    1000,
                    'ASR completed'
                );
            }
        } catch (\Throwable $error) {
            $this->fail($error);
        }
    }


    public function onPing(
        WebSocketConnectionInterface $connection,
        string $payload
    ): void {
        // request-sdk 自动回复 Pong。
    }

    public function onPong(
        WebSocketConnectionInterface $connection,
        string $payload
    ): void {
    }

    public function onBufferFull(
        WebSocketConnectionInterface $connection
    ): void {
        try {
            $this->listener->onBufferFull($this);
        } catch (\Throwable $error) {
            $this->fail($error);
        }
    }

    public function onBufferDrain(
        WebSocketConnectionInterface $connection
    ): void {
        try {
            $this->listener->onBufferDrain($this);
        } catch (\Throwable $error) {
            $this->fail($error);
        }
    }

    public function onClose(
        WebSocketConnectionInterface $connection,
        WebSocketCloseInfo $info
    ): void {
        $previous = $this->state;

        if (
            $previous
            === RealtimeAsrSessionState::CANCELLED
        ) {
            // 保持CANCELLED。
        } elseif (
            $previous
            === RealtimeAsrSessionState::COMPLETED
        ) {
            // 保持COMPLETED。
        } elseif (!$previous->terminal()) {
            $this->state =
                RealtimeAsrSessionState::FAILED;

            $this->emitError(new ProtocolException(
                'ASR WebSocket closed before final package'
            ));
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
        /*
         * COMPLETED、CANCELLED、FAILED或CLOSED之后，
         * 关闭阶段的传输错误不能覆盖已经确定的业务终态。
         */
        if ($this->state->terminal()) {
            return;
        }

        $this->fail($error, false);
    }


    private function sendBinary(string $frame): void
    {
        if (
            $this->native === null
            || !$this->native->isOpen()
        ) {
            throw new ProtocolException(
                'ASR WebSocket is not open'
            );
        }

        $this->native->sendBinary($frame);
    }

    private function mapResult(
        VolcAsrV3Frame $frame,
        array $payload
    ): RealtimeAsrResult {
        $payloadMessage = is_array(
            $payload['payload_msg'] ?? null
        )
            ? $payload['payload_msg']
            : $payload;

        $audioInfo = is_array(
            $payloadMessage['audio_info'] ?? null
        )
            ? $payloadMessage['audio_info']
            : [];

        $resultObject = $this->resultObject(
            $payloadMessage
        );

        $utterances = [];

        foreach (
            is_array($resultObject['utterances'] ?? null)
                ? $resultObject['utterances']
                : []
            as $utterance
        ) {
            if (is_array($utterance)) {
                $utterances[] =
                    AsrUtterance::fromArray($utterance);
            }
        }

        $additions = $resultObject['additions']
            ?? $payloadMessage['additions']
            ?? [];

        if (is_string($additions) && $additions !== '') {
            try {
                $decoded = json_decode(
                    $additions,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );

                $additions = is_array($decoded)
                    ? $decoded
                    : ['value' => $decoded];
            } catch (\JsonException) {
                $additions = [
                    '_raw' => $additions,
                ];
            }
        }

        return new RealtimeAsrResult(
            code: $frame->code,
            event: $frame->event ?? 0,
            lastPackage: $frame->lastPackage,
            payloadSequence: $frame->sequence ?? 0,
            payloadSize: $frame->payloadSize,
            text: (string)($resultObject['text'] ?? ''),
            translatedText: is_string(
                $resultObject['translated_text'] ?? null
            )
                ? $resultObject['translated_text']
                : null,
            audioDurationMs: isset($audioInfo['duration'])
                ? (int)$audioInfo['duration']
                : null,
            providerLogId: is_string(
                $additions['log_id'] ?? null
            )
                ? $additions['log_id']
                : $this->providerLogId,
            utterances: $utterances,
            additions: is_array($additions)
                ? $additions
                : [],
            raw: $payload,
        );
    }
    /**
     * 判断服务端Payload是否包含实际识别结果。
     *
     * 初始化确认帧通常只有code等协议字段，
     * 不应作为空识别结果交给业务。
     *
     * @param array<string,mixed> $payload
     */
    private function hasRecognitionResult(
        array $payload
    ): bool {
        $payloadMessage = is_array(
            $payload['payload_msg'] ?? null
        )
            ? $payload['payload_msg']
            : $payload;

        return array_key_exists(
                'result',
                $payloadMessage
            )
            && is_array(
                $payloadMessage['result']
            );
    }

    private function resultObject(
        array $payload
    ): array {
        $result = $payload['result'] ?? [];

        if (!is_array($result)) {
            return [];
        }

        if (array_is_list($result)) {
            $first = $result[0] ?? [];

            return is_array($first) ? $first : [];
        }

        return $result;
    }

    private function providerError(
        VolcAsrV3Frame $frame,
        array $payload = []
    ): ProviderException {
        if (
            $payload === []
            && $frame->payload !== ''
            && $frame->serialization->value === 1
        ) {
            try {
                $payload = $frame->jsonPayload();
            } catch (\Throwable) {
                $payload = [];
            }
        }

        $payloadMessage = is_array(
            $payload['payload_msg'] ?? null
        )
            ? $payload['payload_msg']
            : [];

        $code = match (true) {
            $frame->code !== 0 =>
            (string)$frame->code,

            isset($payload['code']) =>
            (string)$payload['code'],

            isset($payloadMessage['code']) =>
            (string)$payloadMessage['code'],

            default => null,
        };

        $message = (string)(
            $payload['message']
            ?? $payloadMessage['message']
            ?? 'Volcengine realtime ASR failed'
        );

        return new ProviderException(
            message: $message,
            provider: $this->providerName,
            providerCode: $code,
            requestId:
            $this->providerLogId ?? $this->id,
            retryable:
            $code !== null
            && str_starts_with($code, '55')
            && !$this->resultReceived,
            partialOutputReceived:
            $this->resultReceived,
            possiblyCharged:
            $this->initialRequestSent
            || $this->resultReceived,
        );
    }


    private function fail(
        \Throwable $error,
        bool $close = true
    ): void {
        if ($this->state->terminal()) {
            return;
        }

        if (
            $this->state
            !== RealtimeAsrSessionState::CANCELLED
        ) {
            $this->state =
                RealtimeAsrSessionState::FAILED;

            $this->emitError($error);
        }

        if (
            $close
            && $this->native !== null
            && $this->native->isOpen()
        ) {
            $this->native->cancel(
                'ASR processing failed'
            );
        }
    }

    private function emitReady(): void
    {
        if ($this->readyEmitted) {
            return;
        }

        $this->readyEmitted = true;

        /*
         * 不吞掉回调异常，由onBinary()统一捕获。
         */
        $this->listener->onReady($this);
    }

    private function emitComplete(
        RealtimeAsrResult $result
    ): void {
        if ($this->completeEmitted) {
            return;
        }

        $this->completeEmitted = true;

        $this->listener->onComplete(
            $this,
            $result
        );
    }
    private function emitCancelled(): void
    {
        if ($this->cancelledEmitted) {
            return;
        }

        $this->cancelledEmitted = true;

        try {
            $this->listener->onCancelled(
                $this,
                $this->cancelReason
            );
        } catch (\Throwable) {
            /*
             * 取消通知已经处于终止边界，
             * 不再转换为普通错误。
             */
        }
    }

    private function emitError(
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
}
