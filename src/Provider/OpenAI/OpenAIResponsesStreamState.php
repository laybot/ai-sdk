<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\OpenAI;

use LayBot\Ai\DTO\ResponsesStreamResult;
use LayBot\Ai\DTO\StreamEvent;
use LayBot\Ai\DTO\Usage;
use LayBot\Ai\Enum\StreamEventType;
use LayBot\Ai\Exception\ProtocolException;
use LayBot\Ai\Exception\ProviderException;
use LayBot\Request\DTO\ResponseHead;
use LayBot\Request\DTO\SseEvent;
use LayBot\Request\DTO\StreamResult;
use LayBot\Request\Support\Json;

final class OpenAIResponsesStreamState
{
    private int $sequence = 0;

    private bool $started = false;

    private bool $finished = false;

    private bool $terminalEventReceived = false;

    private bool $receivedAnyDelta = false;

    private string $text = '';

    private string $reasoningText = '';

    private ?string $responseId = null;

    private ?string $model = null;

    private string $status = 'in_progress';

    private Usage $usage;

    /** @var list<array<string,mixed>> */
    private array $output = [];

    /** @var array<string,mixed> */
    private array $response = [];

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
        $this->responseId ??= $head->requestId();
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
            providerRequestId: $this->responseId,
        ));
    }

    public function consume(SseEvent $event): void
    {
        if ($event->comment || trim($event->data) === '') {
            return;
        }

        if ($this->finished) {
            throw new ProtocolException(
                'Responses stream received data after completion'
            );
        }

        $payload = Json::decodeArray($event->data);

        $type = is_string($payload['type'] ?? null)
            ? $payload['type']
            : $event->event;

        if ($type === null || $type === '') {
            throw new ProtocolException(
                'Responses stream event has no type'
            );
        }

        $this->start();

        switch ($type) {
            case 'response.created':
            case 'response.in_progress':
                $this->captureResponse(
                    is_array($payload['response'] ?? null)
                        ? $payload['response']
                        : []
                );
                return;

            case 'response.output_text.delta':
                $delta = $payload['delta'] ?? null;

                if (!is_string($delta)) {
                    throw new ProtocolException(
                        'response.output_text.delta has invalid delta'
                    );
                }

                if ($delta !== '') {
                    $this->markDelta();
                    $this->text .= $delta;

                    $this->emit(new StreamEvent(
                        type: StreamEventType::TEXT_DELTA,
                        sequence: ++$this->sequence,
                        provider: $this->provider,
                        textDelta: $delta,
                        accumulatedTextLength:
                        strlen($this->text),
                        model: $this->model,
                        providerRequestId: $this->responseId,
                        rawMetadata: $payload,
                    ));
                }

                return;

            case 'response.reasoning_summary_text.delta':
            case 'response.reasoning_text.delta':
                $delta = $payload['delta'] ?? null;

                if (!is_string($delta)) {
                    throw new ProtocolException(
                        "{$type} has invalid delta"
                    );
                }

                if ($delta !== '') {
                    $this->markDelta();
                    $this->reasoningText .= $delta;

                    $this->emit(new StreamEvent(
                        type:
                        StreamEventType::REASONING_DELTA,
                        sequence: ++$this->sequence,
                        provider: $this->provider,
                        textDelta: $delta,
                        accumulatedTextLength:
                        strlen($this->text),
                        model: $this->model,
                        providerRequestId: $this->responseId,
                        rawMetadata: $payload,
                    ));
                }

                return;

            case 'response.function_call_arguments.delta':
                $this->emit(new StreamEvent(
                    type: StreamEventType::TOOL_CALL_DELTA,
                    sequence: ++$this->sequence,
                    provider: $this->provider,
                    textDelta: is_string(
                        $payload['delta'] ?? null
                    )
                        ? $payload['delta']
                        : '',
                    accumulatedTextLength:
                    strlen($this->text),
                    model: $this->model,
                    providerRequestId: $this->responseId,
                    rawMetadata: $payload,
                ));
                return;

            case 'response.output_item.added':
            case 'response.output_item.done':
            case 'response.content_part.added':
            case 'response.content_part.done':
            case 'response.output_text.done':
            case 'response.function_call_arguments.done':
                return;

            case 'response.completed':
            case 'response.incomplete':
                $response = is_array(
                    $payload['response'] ?? null
                )
                    ? $payload['response']
                    : [];

                $this->captureResponse($response);

                $this->status = $type === 'response.completed'
                    ? 'completed'
                    : 'incomplete';

                $this->terminalEventReceived = true;

                if (is_array($response['usage'] ?? null)) {
                    $this->usage = Usage::fromResponses(
                        $response['usage']
                    );

                    $this->emit(new StreamEvent(
                        type: StreamEventType::USAGE,
                        sequence: ++$this->sequence,
                        provider: $this->provider,
                        accumulatedTextLength:
                        strlen($this->text),
                        model: $this->model,
                        providerRequestId: $this->responseId,
                        usage: $this->usage,
                        rawMetadata: $response['usage'],
                    ));
                }

                return;

            case 'response.failed':
                $response = is_array(
                    $payload['response'] ?? null
                )
                    ? $payload['response']
                    : [];

                $this->captureResponse($response);

                $error = is_array($response['error'] ?? null)
                    ? $response['error']
                    : [];

                throw new ProviderException(
                    message: (string)(
                        $error['message']
                        ?? 'OpenAI Responses request failed'
                    ),
                    provider: $this->provider,
                    providerCode: isset($error['code'])
                        ? (string)$error['code']
                        : null,
                    requestId: $this->responseId,
                    retryable: false,
                    partialOutputReceived:
                    $this->receivedAnyDelta,
                    possiblyCharged:
                    $this->receivedAnyDelta
                    || $this->responseId !== null,
                );

            case 'error':
                $error = is_array($payload['error'] ?? null)
                    ? $payload['error']
                    : $payload;

                throw new ProviderException(
                    message: (string)(
                        $error['message']
                        ?? 'OpenAI Responses stream error'
                    ),
                    provider: $this->provider,
                    providerCode: isset($error['code'])
                        ? (string)$error['code']
                        : null,
                    requestId: $this->responseId,
                    retryable: false,
                    partialOutputReceived:
                    $this->receivedAnyDelta,
                    possiblyCharged:
                    $this->receivedAnyDelta
                    || $this->responseId !== null,
                );

            default:
                /*
                 * Responses API 会持续增加细分事件。
                 * 未知但格式正确的事件保留在原始数据中，不把它误当文本。
                 */
                return;
        }
    }

    public function complete(
        StreamResult $transportResult
    ): ResponsesStreamResult {
        if ($this->finished) {
            throw new ProtocolException(
                'Responses completion emitted more than once'
            );
        }

        if (!$this->terminalEventReceived) {
            throw new ProtocolException(
                'Responses stream ended without a terminal event'
            );
        }

        $this->responseId ??= $transportResult->requestId();
        $this->start();
        $this->finished = true;

        $completed = $this->status === 'completed';

        $this->emit(new StreamEvent(
            type: StreamEventType::FINISH,
            sequence: ++$this->sequence,
            provider: $this->provider,
            accumulatedTextLength: strlen($this->text),
            model: $this->model,
            providerRequestId: $this->responseId,
            usage: $this->usage,
            finishReason: $this->status,
            rawMetadata: $this->response,
        ));

        return new ResponsesStreamResult(
            provider: $this->provider,
            id: $this->responseId,
            model: $this->model,
            status: $this->status,
            text: $this->text,
            reasoningText: $this->reasoningText,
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
            completed: $completed,
            possiblyCharged:
            $this->receivedAnyDelta
            || $this->responseId !== null,
            output: $this->output,
            rawMetadata: [
                'response' => $this->response,
                'transport' => [
                    'status' => $transportResult->status,
                    'termination' =>
                        $transportResult->termination->value,
                    'bytes_received' =>
                        $transportResult->bytesReceived,
                    'duration_ms' =>
                        $transportResult->durationMs,
                ],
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
            providerRequestId: $this->responseId,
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

    /**
     * @param array<string,mixed> $response
     */
    private function captureResponse(array $response): void
    {
        if ($response === []) {
            return;
        }

        $this->response = $response;

        if (is_string($response['id'] ?? null)) {
            $this->responseId = $response['id'];
        }

        if (is_string($response['model'] ?? null)) {
            $this->model = $response['model'];
        }

        if (is_string($response['status'] ?? null)) {
            $this->status = $response['status'];
        }

        if (is_array($response['output'] ?? null)) {
            $this->output = $response['output'];

            /*
             * 部分兼容实现只在最终response.output中提供正文，
             * 没有发送response.output_text.delta。
             *
             * 仅在尚未收到正文Delta时兜底，避免重复拼接。
             */
            if ($this->text === '') {
                $this->text =
                    $this->extractOutputText(
                        $this->output
                    );
            }
        }
    }

    /**
     * @param list<mixed> $output
     */
    private function extractOutputText(
        array $output
    ): string {
        $text = '';

        foreach ($output as $item) {
            if (!is_array($item)) {
                continue;
            }

            $content = is_array(
                $item['content'] ?? null
            )
                ? $item['content']
                : [];

            foreach ($content as $part) {
                if (
                    is_array($part)
                    && ($part['type'] ?? null)
                    === 'output_text'
                    && is_string(
                        $part['text'] ?? null
                    )
                ) {
                    $text .= $part['text'];
                }
            }
        }

        return $text;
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
