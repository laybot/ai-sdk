<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\Anthropic;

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

final class AnthropicStreamState
{
    private int $sequence = 0;
    private bool $started = false;
    private bool $finished = false;
    private bool $messageStopReceived = false;
    private bool $receivedAnyDelta = false;

    private string $text = '';
    private string $reasoningText = '';
    private string $encryptedReasoning = '';
    private ?string $requestId = null;
    private ?string $model = null;
    private ?string $finishReason = null;
    private Usage $usage;

    /** @var array<int,array<string,mixed>> */
    private array $contentBlocks = [];

    /** @var array<int,string> */
    private array $toolJsonBuffers = [];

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
        callable $onEvent
    ) {
        $this->onEvent = \Closure::fromCallable($onEvent);
        $this->usage = new Usage();
        $this->startedAt = hrtime(true);
    }

    public function setResponseHead(ResponseHead $head): void
    {
        $this->requestId ??= $head->requestId();
    }

    public function consume(SseEvent $event): void
    {
        if ($event->comment || trim($event->data) === '') {
            return;
        }

        if ($this->finished) {
            throw new ProtocolException(
                'Anthropic stream received data after completion'
            );
        }

        $payload = Json::decodeArray($event->data);
        $this->lastPayload = $payload;

        $type = is_string($payload['type'] ?? null)
            ? $payload['type']
            : $event->event;

        if ($type === null || $type === '') {
            throw new ProtocolException(
                'Anthropic stream event has no type'
            );
        }

        switch ($type) {
            case 'message_start':
                $message = is_array(
                    $payload['message'] ?? null
                )
                    ? $payload['message']
                    : [];

                $this->requestId = is_string(
                    $message['id'] ?? null
                )
                    ? $message['id']
                    : $this->requestId;

                $this->model = is_string(
                    $message['model'] ?? null
                )
                    ? $message['model']
                    : $this->model;

                if (is_array($message['usage'] ?? null)) {
                    $this->usage = Usage::fromAnthropic(
                        $message['usage']
                    );
                }

                $this->start();
                return;

            case 'content_block_start':
                $index = (int)($payload['index'] ?? 0);
                $block = is_array(
                    $payload['content_block'] ?? null
                )
                    ? $payload['content_block']
                    : [];

                $this->contentBlocks[$index] = $block;

                if (($block['type'] ?? null) === 'tool_use') {
                    $this->toolJsonBuffers[$index] = '';
                }

                return;

            case 'content_block_delta':
                $this->consumeDelta($payload);
                return;

            case 'content_block_stop':
                $this->finishContentBlock(
                    (int)($payload['index'] ?? 0)
                );
                return;

            case 'message_delta':
                $delta = is_array($payload['delta'] ?? null)
                    ? $payload['delta']
                    : [];

                if (is_string($delta['stop_reason'] ?? null)) {
                    $this->finishReason = $delta['stop_reason'];
                }

                if (is_array($payload['usage'] ?? null)) {
                    $this->usage = $this->usage
                        ->mergeAnthropic($payload['usage']);

                    $this->emit(new StreamEvent(
                        type: StreamEventType::USAGE,
                        sequence: ++$this->sequence,
                        provider: $this->provider,
                        accumulatedTextLength:
                        strlen($this->text),
                        model: $this->model,
                        providerRequestId: $this->requestId,
                        usage: $this->usage,
                        rawMetadata: $payload['usage'],
                    ));
                }

                return;

            case 'message_stop':
                $this->messageStopReceived = true;
                return;

            case 'ping':
                return;

            case 'error':
                $error = is_array($payload['error'] ?? null)
                    ? $payload['error']
                    : [];

                throw new ProviderException(
                    message: (string)(
                        $error['message']
                        ?? 'Anthropic stream error'
                    ),
                    provider: $this->provider,
                    providerCode: isset($error['type'])
                        ? (string)$error['type']
                        : null,
                    requestId: $this->requestId,
                    retryable: false,
                    partialOutputReceived:
                    $this->receivedAnyDelta,
                    possiblyCharged:
                    $this->receivedAnyDelta
                    || $this->requestId !== null,
                );

            default:
                return;
        }
    }

    public function complete(
        StreamResult $transport
    ): ChatStreamResult {
        if ($this->finished) {
            throw new ProtocolException(
                'Anthropic completion emitted more than once'
            );
        }

        if (!$this->messageStopReceived) {
            throw new ProtocolException(
                'Anthropic stream ended without message_stop'
            );
        }

        foreach (array_keys($this->toolJsonBuffers) as $index) {
            $this->finishContentBlock($index);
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
            encryptedReasoning:
            $this->encryptedReasoning === ''
                ? null
                : $this->encryptedReasoning,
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
            model: $this->model,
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

    private function consumeDelta(array $payload): void
    {
        $index = (int)($payload['index'] ?? 0);
        $delta = is_array($payload['delta'] ?? null)
            ? $payload['delta']
            : [];

        $type = (string)($delta['type'] ?? '');

        switch ($type) {
            case 'text_delta':
                $text = (string)($delta['text'] ?? '');

                if ($text !== '') {
                    $this->markDelta();
                    $this->text .= $text;

                    $this->emit(new StreamEvent(
                        type: StreamEventType::TEXT_DELTA,
                        sequence: ++$this->sequence,
                        provider: $this->provider,
                        textDelta: $text,
                        accumulatedTextLength:
                        strlen($this->text),
                        model: $this->model,
                        providerRequestId: $this->requestId,
                        rawMetadata: $payload,
                    ));
                }
                break;

            case 'thinking_delta':
                $thinking = (string)(
                    $delta['thinking'] ?? ''
                );

                if ($thinking !== '') {
                    $this->markDelta();
                    $this->reasoningText .= $thinking;

                    $this->emit(new StreamEvent(
                        type:
                        StreamEventType::REASONING_DELTA,
                        sequence: ++$this->sequence,
                        provider: $this->provider,
                        textDelta: $thinking,
                        accumulatedTextLength:
                        strlen($this->text),
                        model: $this->model,
                        providerRequestId: $this->requestId,
                        rawMetadata: $payload,
                    ));
                }
                break;

            case 'input_json_delta':
                $this->markDelta();

                $partialJson = (string)(
                    $delta['partial_json'] ?? ''
                );

                $this->toolJsonBuffers[$index] =
                    ($this->toolJsonBuffers[$index] ?? '')
                    . $partialJson;

                $this->emit(new StreamEvent(
                    type: StreamEventType::TOOL_CALL_DELTA,
                    sequence: ++$this->sequence,
                    provider: $this->provider,
                    textDelta: $partialJson,
                    accumulatedTextLength:
                    strlen($this->text),
                    model: $this->model,
                    providerRequestId: $this->requestId,
                    rawMetadata: $payload,
                ));
                break;

            case 'signature_delta':
                $signature = (string)(
                    $delta['signature'] ?? ''
                );

                if ($signature !== '') {
                    $this->markDelta();
                    $this->encryptedReasoning .=
                        $signature;

                    $this->emit(new StreamEvent(
                        type:
                        StreamEventType::ENCRYPTED_REASONING,
                        sequence: ++$this->sequence,
                        provider: $this->provider,
                        textDelta: $signature,
                        accumulatedTextLength:
                        strlen($this->text),
                        model: $this->model,
                        providerRequestId:
                        $this->requestId,
                        rawMetadata: $payload,
                    ));
                }

                break;
        }
    }

    private function finishContentBlock(int $index): void
    {
        if (!array_key_exists($index, $this->toolJsonBuffers)) {
            return;
        }

        $block = $this->contentBlocks[$index] ?? [];
        $raw = $this->toolJsonBuffers[$index];

        try {
            $input = $raw === ''
                ? []
                : json_decode(
                    $raw,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );
        } catch (\JsonException) {
            $input = [
                '_raw' => $raw,
                '_invalid_json' => true,
            ];
        }

        $this->toolCalls[] = [
            'id' => $block['id'] ?? null,
            'type' => 'function',
            'function' => [
                'name' => $block['name'] ?? null,
                'arguments' => $raw,
            ],
            'input' => $input,
        ];

        unset(
            $this->toolJsonBuffers[$index],
            $this->contentBlocks[$index]
        );
    }

    private function start(): void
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
