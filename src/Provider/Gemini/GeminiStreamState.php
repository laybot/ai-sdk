<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\Gemini;

use LayBot\Ai\DTO\ChatStreamResult;
use LayBot\Ai\DTO\StreamEvent;
use LayBot\Ai\DTO\Usage;
use LayBot\Ai\Enum\StreamEventType;
use LayBot\Ai\Exception\ProtocolException;
use LayBot\Ai\Exception\ProviderException;
use LayBot\Request\DTO\ResponseHead;
use LayBot\Request\DTO\SseEvent;
use LayBot\Request\DTO\StreamResult;
use LayBot\Request\Support\Json;

final class GeminiStreamState
{
    private int $sequence = 0;

    private bool $started = false;

    private bool $finished = false;

    private bool $terminalObserved = false;

    private bool $receivedAnyDelta = false;

    private string $text = '';

    private string $reasoningText = '';

    private ?string $model = null;

    private ?string $requestId = null;

    private ?string $finishReason = null;

    private Usage $usage;

    /** @var list<array<string,mixed>> */
    private array $toolCalls = [];

    /** @var array<string,mixed> */
    private array $lastPayload = [];

    private int $startedAt;

    private ?int $firstTokenAt = null;

    /** @var \Closure(StreamEvent):void */
    private \Closure $onEvent;

    public function __construct(
        private readonly string $provider,
        callable $onEvent,
        ?string $model = null
    ) {
        $this->onEvent =
            \Closure::fromCallable($onEvent);

        $this->usage = new Usage();
        $this->startedAt = hrtime(true);
        $this->model = $model;
    }

    public function setResponseHead(ResponseHead $head): void
    {
        $this->requestId ??= $head->requestId();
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
            providerRequestId: $this->requestId,
        ));
    }

    public function consume(SseEvent $event): void
    {
        if ($event->comment || trim($event->data) === '') {
            return;
        }

        if ($this->finished) {
            throw new ProtocolException(
                'Gemini stream received data after completion'
            );
        }

        $payload = Json::decodeArray($event->data);
        $this->lastPayload = $payload;
        $this->start();

        $promptFeedback = is_array(
            $payload['promptFeedback'] ?? null
        )
            ? $payload['promptFeedback']
            : [];

        if (
            isset($promptFeedback['blockReason'])
            && $promptFeedback['blockReason'] !== ''
        ) {
            throw new ProviderException(
                message: 'Gemini prompt was blocked: '
                . (string)$promptFeedback['blockReason'],
                provider: $this->provider,
                providerCode:
                (string)$promptFeedback['blockReason'],
                requestId: $this->requestId,
                retryable: false,
                partialOutputReceived:
                $this->receivedAnyDelta,
                possiblyCharged:
                $this->receivedAnyDelta,
            );
        }

        if (is_array($payload['usageMetadata'] ?? null)) {
            $this->usage = Usage::fromGemini(
                $payload['usageMetadata']
            );

            $this->emit(new StreamEvent(
                type: StreamEventType::USAGE,
                sequence: ++$this->sequence,
                provider: $this->provider,
                accumulatedTextLength:
                strlen($this->text),
                model: $this->model,
                providerRequestId: $this->requestId,
                usage: $this->usage,
                rawMetadata: $payload['usageMetadata'],
            ));
        }

        $candidates = $payload['candidates'] ?? [];

        if (!is_array($candidates)) {
            throw new ProtocolException(
                'Gemini candidates must be an array'
            );
        }

        foreach ($candidates as $candidate) {
            if (!is_array($candidate)) {
                continue;
            }

            $content = is_array(
                $candidate['content'] ?? null
            )
                ? $candidate['content']
                : [];

            $parts = is_array($content['parts'] ?? null)
                ? $content['parts']
                : [];

            foreach ($parts as $part) {
                if (!is_array($part)) {
                    continue;
                }

                $text = $part['text'] ?? null;

                if (is_string($text) && $text !== '') {
                    $this->markDelta();

                    if (($part['thought'] ?? false) === true) {
                        $this->reasoningText .= $text;

                        $this->emit(new StreamEvent(
                            type:
                            StreamEventType::REASONING_DELTA,
                            sequence: ++$this->sequence,
                            provider: $this->provider,
                            textDelta: $text,
                            accumulatedTextLength:
                            strlen($this->text),
                            model: $this->model,
                            providerRequestId:
                            $this->requestId,
                            rawMetadata: $part,
                        ));
                    } else {
                        $this->text .= $text;

                        $this->emit(new StreamEvent(
                            type: StreamEventType::TEXT_DELTA,
                            sequence: ++$this->sequence,
                            provider: $this->provider,
                            textDelta: $text,
                            accumulatedTextLength:
                            strlen($this->text),
                            model: $this->model,
                            providerRequestId:
                            $this->requestId,
                            rawMetadata: $part,
                        ));
                    }
                }

                if (is_array($part['functionCall'] ?? null)) {
                    $this->markDelta();

                    $functionCall =
                        $part['functionCall'];

                    $arguments = is_array(
                        $functionCall['args'] ?? null
                    )
                        ? $functionCall['args']
                        : [];

                    $toolCall = [
                        'id' => null,
                        'type' => 'function',
                        'function' => [
                            'name' => (string)(
                                $functionCall['name']
                                ?? ''
                            ),
                            'arguments' => json_encode(
                                $arguments,
                                JSON_THROW_ON_ERROR
                                | JSON_UNESCAPED_UNICODE
                                | JSON_UNESCAPED_SLASHES
                            ),
                        ],
                        'input' => $arguments,
                    ];

                    $this->toolCalls[] = $toolCall;

                    $this->emit(new StreamEvent(
                        type:
                        StreamEventType::TOOL_CALL_DELTA,
                        sequence: ++$this->sequence,
                        provider: $this->provider,
                        accumulatedTextLength:
                        strlen($this->text),
                        model: $this->model,
                        providerRequestId:
                        $this->requestId,
                        rawMetadata: $toolCall,
                    ));
                }
            }

            $finishReason = $candidate['finishReason'] ?? null;

            if (
                is_string($finishReason)
                && $finishReason !== ''
                && $finishReason !== 'FINISH_REASON_UNSPECIFIED'
            ) {
                $this->finishReason = $finishReason;
                $this->terminalObserved = true;
            }
        }
    }

    public function complete(
        StreamResult $transport
    ): ChatStreamResult {
        if ($this->finished) {
            throw new ProtocolException(
                'Gemini completion emitted more than once'
            );
        }

        if (!$this->terminalObserved) {
            throw new ProtocolException(
                'Gemini stream ended without finishReason'
            );
        }

        $this->requestId ??= $transport->requestId();
        $this->start();
        $this->finished = true;

        $this->emit(new StreamEvent(
            type: StreamEventType::FINISH,
            sequence: ++$this->sequence,
            provider: $this->provider,
            accumulatedTextLength: strlen($this->text),
            model: $this->model,
            providerRequestId: $this->requestId,
            usage: $this->usage,
            finishReason: $this->finishReason,
            rawMetadata: $this->lastPayload,
        ));

        return new ChatStreamResult(
            provider: $this->provider,
            text: $this->text,
            reasoningText: $this->reasoningText,
            encryptedReasoning: null,
            model: $this->model,
            providerRequestId: $this->requestId,
            finishReason: $this->finishReason,
            usage: $this->usage,
            durationMs: $this->elapsedMs(),
            firstTokenDurationMs:
            $this->firstTokenAt === null
                ? 0.0
                : (
                    $this->firstTokenAt
                    - $this->startedAt
                ) / 1_000_000,
            receivedAnyDelta: $this->receivedAnyDelta,
            completed: true,
            possiblyCharged:
            $this->receivedAnyDelta
            || $this->requestId !== null,
            toolCalls: $this->toolCalls,
            rawMetadata: [
                'transport' => [
                    'status' => $transport->status,
                    'termination' =>
                        $transport->termination->value,
                    'bytes_received' =>
                        $transport->bytesReceived,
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
            providerRequestId: $this->requestId,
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

    private function markDelta(): void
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
