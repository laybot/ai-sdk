<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\OpenAICompatible;

use LayBot\Ai\DTO\ChatStreamResult;
use LayBot\Ai\DTO\StreamEvent;
use LayBot\Ai\DTO\Usage;
use LayBot\Ai\Enum\StreamEventType;
use LayBot\Ai\Exception\ProtocolException;
use LayBot\Ai\Exception\ProviderException;
use LayBot\Request\DTO\ResponseHead;
use LayBot\Request\DTO\SseEvent;
use LayBot\Request\DTO\StreamResult;
use LayBot\Request\Enum\StreamTermination;
use LayBot\Request\Support\Json;

final class OpenAIStreamState
{
    private int $sequence = 0;

    private bool $started = false;

    private bool $finished = false;

    private bool $receivedAnyDelta = false;

    private string $text = '';

    private string $reasoningText = '';

    private ?string $encryptedReasoning = null;

    private ?string $model = null;

    private ?string $providerRequestId = null;

    private ?string $finishReason = null;

    private Usage $usage;

    private OpenAIToolCallAccumulator $toolCalls;

    /** @var array<string,mixed> */
    private array $lastPayload = [];

    private int $startedAt;

    private ?int $firstTokenAt = null;

    /**
     * @param \Closure(StreamEvent):void $onEvent
     */
    public function __construct(
        private readonly string $provider,
        private readonly bool $requireDoneToken,
        private readonly bool $requireFinishReason,
        private readonly \Closure $onEvent,
    ){
        $this->startedAt = hrtime(true);
        $this->toolCalls = new OpenAIToolCallAccumulator();
        $this->usage = new Usage();
    }

    public static function create(
        string $provider,
        bool $requireDoneToken,
        bool $requireFinishReason,
        callable $onEvent
    ): self {
        return new self(
            $provider,
            $requireDoneToken,
            $requireFinishReason,
            \Closure::fromCallable($onEvent)
        );
    }

    public function setResponseHead(ResponseHead $head): void
    {
        $this->providerRequestId ??= $head->requestId();
    }

    public function start(): void
    {
        if ($this->started) {
            return;
        }

        $this->started = true;

        $this->emit(new StreamEvent(
            type: StreamEventType::START,
            sequence: ++$this->sequence,
            provider: $this->provider,
            model: $this->model,
            providerRequestId: $this->providerRequestId,
        ));
    }

    public function consume(SseEvent $event): void
    {
        if ($event->comment || trim($event->data) === '') {
            return;
        }

        if ($this->finished) {
            throw new ProtocolException(
                'received stream payload after completion'
            );
        }

        $payload = Json::decodeArray($event->data);
        $this->lastPayload = $payload;

        $this->providerRequestId ??=
            isset($payload['id'])
                ? (string)$payload['id']
                : null;

        $this->model ??=
            isset($payload['model'])
                ? (string)$payload['model']
                : null;

        $this->start();

        if (is_array($payload['error'] ?? null)) {
            $providerError = $payload['error'];

            throw new ProviderException(
                message: (string)(
                    $providerError['message']
                    ?? 'provider stream returned an error'
                ),
                provider: $this->provider,
                providerCode: isset($providerError['code'])
                    ? (string)$providerError['code']
                    : null,
                requestId: $this->providerRequestId,
                retryable: false,
                partialOutputReceived:
                $this->receivedAnyDelta,
                possiblyCharged:
                $this->receivedAnyDelta
                || $this->providerRequestId !== null,
            );
        }

        if (is_array($payload['usage'] ?? null)) {
            $this->usage = Usage::fromOpenAi(
                $payload['usage']
            );

            $this->emit(new StreamEvent(
                type: StreamEventType::USAGE,
                sequence: ++$this->sequence,
                provider: $this->provider,
                accumulatedTextLength: strlen($this->text),
                model: $this->model,
                providerRequestId:
                $this->providerRequestId,
                usage: $this->usage,
                rawMetadata: $payload,
            ));
        }

        $choices = $payload['choices'] ?? [];

        if (!is_array($choices)) {
            throw new ProtocolException(
                'stream choices must be an array'
            );
        }

        foreach ($choices as $choice) {
            if (!is_array($choice)) {
                continue;
            }
            $choiceIndex = isset($choice['index'])
                ? (int)$choice['index']
                : 0;

            $delta = is_array($choice['delta'] ?? null)
                ? $choice['delta']
                : [];

            $content = $delta['content'] ?? null;

            if (is_string($content) && $content !== '') {
                $this->markFirstDelta();
                $this->text .= $content;
                $this->receivedAnyDelta = true;

                $this->emit(new StreamEvent(
                    type: StreamEventType::TEXT_DELTA,
                    sequence: ++$this->sequence,
                    provider: $this->provider,
                    textDelta: $content,
                    accumulatedTextLength:
                    strlen($this->text),
                    model: $this->model,
                    providerRequestId:
                    $this->providerRequestId,
                    rawMetadata: $choice,
                ));
            }

            $reasoning =
                $delta['reasoning_content'] ?? null;

            if (is_string($reasoning) && $reasoning !== '') {
                $this->markFirstDelta();
                $this->reasoningText .= $reasoning;

                $this->emit(new StreamEvent(
                    type:
                    StreamEventType::REASONING_DELTA,
                    sequence: ++$this->sequence,
                    provider: $this->provider,
                    textDelta: $reasoning,
                    accumulatedTextLength:
                    strlen($this->text),
                    model: $this->model,
                    providerRequestId:
                    $this->providerRequestId,
                    rawMetadata: $choice,
                ));
            }

            $encrypted =
                $delta['encrypted_content'] ?? null;

            if (is_string($encrypted) && $encrypted !== '') {
                $this->markFirstDelta();
                $this->encryptedReasoning = $encrypted;

                $this->emit(new StreamEvent(
                    type:
                    StreamEventType::ENCRYPTED_REASONING,
                    sequence: ++$this->sequence,
                    provider: $this->provider,
                    model: $this->model,
                    providerRequestId:
                    $this->providerRequestId,
                    rawMetadata: [
                        'encrypted_content' => $encrypted,
                    ],
                ));
            }

            if (is_array($delta['tool_calls'] ?? null)) {
                foreach ($delta['tool_calls'] as $toolCall) {
                    if (!is_array($toolCall)) {
                        continue;
                    }

                    $this->markFirstDelta();

                    $this->toolCalls->append(
                        $choiceIndex,
                        $toolCall
                    );

                    /*
                     * 实时事件仍返回当前原始增量，
                     * 最终 ChatStreamResult 返回归并后的工具调用。
                     */
                    $this->emit(new StreamEvent(
                        type: StreamEventType::TOOL_CALL_DELTA,
                        sequence: ++$this->sequence,
                        provider: $this->provider,
                        accumulatedTextLength:
                        strlen($this->text),
                        model: $this->model,
                        providerRequestId:
                        $this->providerRequestId,
                        rawMetadata: [
                            'choice_index' => $choiceIndex,
                            'delta' => $toolCall,
                        ],
                    ));
                }
            }
            if (isset($choice['finish_reason'])) {
                $this->finishReason =
                    (string)$choice['finish_reason'];
            }
        }
    }

    public function complete(
        StreamResult $transportResult
    ): ChatStreamResult {
        if ($this->finished) {
            throw new ProtocolException(
                'stream completion was emitted more than once'
            );
        }

        if (
            $this->requireDoneToken
            && $transportResult->termination
            !== StreamTermination::DONE_TOKEN
        ) {
            throw new ProtocolException(
                'stream ended without the required [DONE] token'
            );
        }

        if (
            $this->requireFinishReason
            && $this->finishReason === null
        ) {
            throw new ProtocolException(
                'stream ended without a choice finish_reason'
            );
        }

        $this->providerRequestId ??=
            $transportResult->requestId();

        $this->start();
        $this->finished = true;

        $duration = $this->elapsedMs();

        $this->emit(new StreamEvent(
            type: StreamEventType::FINISH,
            sequence: ++$this->sequence,
            provider: $this->provider,
            accumulatedTextLength: strlen($this->text),
            model: $this->model,
            providerRequestId: $this->providerRequestId,
            usage: $this->usage,
            finishReason: $this->finishReason,
            rawMetadata: $this->lastPayload,
        ));

        return new ChatStreamResult(
            provider: $this->provider,
            text: $this->text,
            reasoningText: $this->reasoningText,
            encryptedReasoning:
            $this->encryptedReasoning,
            model: $this->model,
            providerRequestId:
            $this->providerRequestId,
            finishReason: $this->finishReason,
            usage: $this->usage,
            durationMs: $duration,
            firstTokenDurationMs:
            $this->firstTokenAt === null
                ? 0.0
                : (
                    $this->firstTokenAt
                    - $this->startedAt
                ) / 1_000_000,
            receivedAnyDelta:
            $this->receivedAnyDelta,
            completed: true,
            possiblyCharged:
            $this->receivedAnyDelta
            || $this->providerRequestId !== null,
            toolCalls: $this->toolCalls->all(),
            rawMetadata: [
                'transport' => [
                    'status' => $transportResult->status,
                    'termination' =>
                        $transportResult->termination->value,
                    'bytes_received' =>
                        $transportResult->bytesReceived,
                    'duration_ms' =>
                        $transportResult->durationMs,
                ],
                'last_payload' => $this->lastPayload,
            ],
        );
    }

    public function emitError(\Throwable $error): void
    {
        if ($this->finished) {
            return;
        }

        $this->emit(new StreamEvent(
            type: StreamEventType::ERROR,
            sequence: ++$this->sequence,
            provider: $this->provider,
            accumulatedTextLength: strlen($this->text),
            model: $this->model,
            providerRequestId: $this->providerRequestId,
            error: $error,
        ));
    }

    public function receivedAnyDelta(): bool
    {
        return $this->receivedAnyDelta;
    }

    public function finished(): bool
    {
        return $this->finished;
    }

    private function markFirstDelta(): void
    {
        $this->firstTokenAt ??= hrtime(true);
        $this->receivedAnyDelta = true;
    }
    private function emit(StreamEvent $event): void
    {
        ($this->onEvent)($event);
    }

    private function elapsedMs(): float
    {
        return (hrtime(true) - $this->startedAt)
            / 1_000_000;
    }
}
