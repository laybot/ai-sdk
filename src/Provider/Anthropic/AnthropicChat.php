<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\Anthropic;

use LayBot\Ai\Config\ProviderConfig;
use LayBot\Ai\Contract\ChatClientInterface;
use LayBot\Ai\DTO\ChatRequest;
use LayBot\Ai\DTO\ChatResult;
use LayBot\Ai\DTO\ChatStreamResult;
use LayBot\Ai\DTO\Usage;
use LayBot\Ai\Exception\ProviderException;
use LayBot\Ai\Provider\Concerns\CompletionsApi;
use LayBot\Ai\Support\ChatRequestMode;
use LayBot\Ai\Support\ExceptionMapper;
use LayBot\Ai\Support\HttpRuntime;
use LayBot\Request\Contract\AsyncHandleInterface;
use LayBot\Request\DTO\Response;
use LayBot\Request\DTO\ResponseHead;
use LayBot\Request\DTO\StreamResult;

final class AnthropicChat implements ChatClientInterface
{
    use CompletionsApi;

    private readonly HttpRuntime $runtime;

    private readonly AnthropicRequestMapper $mapper;

    public function __construct(
        private readonly ProviderConfig $config
    ) {
        $this->runtime = new HttpRuntime($config);
        $this->mapper = new AnthropicRequestMapper();
    }

    public function create(
        array|ChatRequest $request,
        array $options = []
    ): ChatResult {
        $request = $this->normalizeRequest($request);

        ChatRequestMode::assertNonStreaming(
            $request,
            'create'
        );

        $payload = $this->mapRequest($request);
        $payload['stream'] = false;

        [$http, $httpOptions, $effective] =
            $this->runtime->prepare($options);

        try {
            $response = $http->request(
                method: 'POST',
                path: $this->endpoint(
                    $effective,
                    $options
                ),
                options: array_merge(
                    $httpOptions,
                    ['json' => $payload]
                )
            );

            return $this->mapResult(
                response: $response,
                provider: $effective->name,
            );
        } catch (\Throwable $error) {
            throw ExceptionMapper::provider(
                provider: $effective->name,
                error: $error,
            );
        }
    }

    public function createAsync(
        array|ChatRequest $request,
        callable $onComplete,
        callable $onError,
        array $options = []
    ): AsyncHandleInterface {
        $request = $this->normalizeRequest($request);

        ChatRequestMode::assertNonStreaming(
            $request,
            'createAsync'
        );

        $payload = $this->mapRequest($request);
        $payload['stream'] = false;

        [$http, $httpOptions, $effective] =
            $this->runtime->prepare($options);

        return $http->requestAsync(
            method: 'POST',
            path: $this->endpoint(
                $effective,
                $options
            ),
            options: array_merge(
                $httpOptions,
                ['json' => $payload]
            ),
            onComplete: function (
                Response $response
            ) use (
                $effective,
                $onComplete
            ): void {
                /*
                 * 用户回调异常不能在Provider层吞掉。
                 */
                $onComplete($this->mapResult(
                    response: $response,
                    provider: $effective->name,
                ));
            },
            onError: static function (
                \Throwable $error
            ) use (
                $effective,
                $onError
            ): void {
                $onError(ExceptionMapper::provider(
                    provider: $effective->name,
                    error: $error,
                ));
            }
        );
    }

    public function createStreamed(
        array|ChatRequest $request,
        callable $onEvent,
        array $options = []
    ): ChatStreamResult {
        $request = $this->normalizeRequest($request);

        ChatRequestMode::assertStreaming(
            $request,
            'createStreamed'
        );

        $payload = $this->mapRequest($request);
        $payload['stream'] = true;

        [$http, $httpOptions, $effective] =
            $this->runtime->prepare($options);

        $state = new AnthropicStreamState(
            provider: $effective->name,
            onEvent: $onEvent,
        );

        try {
            $transportResult = $http->streamSse(
                method: 'POST',
                path: $this->endpoint(
                    $effective,
                    $options
                ),
                options: array_merge(
                    $httpOptions,
                    ['json' => $payload]
                ),
                onEvent: $state->consume(...),
                doneToken: null,
            );

            return $state->complete(
                $transportResult
            );
        } catch (\Throwable $error) {
            $mapped = ExceptionMapper::provider(
                provider: $effective->name,
                error: $error,
                partialOutputReceived:
                $state->receivedAnyDelta(),
            );

            if (!$state->finished()) {
                $state->emitError($mapped);
            }

            throw $mapped;
        }
    }

    public function createStreamedAsync(
        array|ChatRequest $request,
        callable $onEvent,
        callable $onComplete,
        callable $onError,
        array $options = []
    ): AsyncHandleInterface {
        $request = $this->normalizeRequest($request);

        ChatRequestMode::assertStreaming(
            $request,
            'createStreamedAsync'
        );

        $payload = $this->mapRequest($request);
        $payload['stream'] = true;

        [$http, $httpOptions, $effective] =
            $this->runtime->prepare($options);

        $state = new AnthropicStreamState(
            provider: $effective->name,
            onEvent: $onEvent,
        );

        return $http->streamSseAsync(
            method: 'POST',
            path: $this->endpoint(
                $effective,
                $options
            ),
            options: array_merge(
                $httpOptions,
                ['json' => $payload]
            ),
            onOpen: static function (
                ResponseHead $head
            ) use ($state): void {
                $state->setResponseHead($head);
            },
            onEvent: $state->consume(...),
            onComplete: static function (
                StreamResult $result
            ) use (
                $state,
                $onComplete
            ): void {
                /*
                 * 状态机异常或用户onComplete异常继续抛给
                 * request-sdk，由其将Handle标记为FAILED。
                 */
                $onComplete($state->complete($result));
            },
            onError: static function (
                \Throwable $error
            ) use (
                $state,
                $effective,
                $onError
            ): void {
                $mapped = ExceptionMapper::provider(
                    provider: $effective->name,
                    error: $error,
                    partialOutputReceived:
                    $state->receivedAnyDelta(),
                );

                if (!$state->finished()) {
                    $state->emitError($mapped);
                }

                $onError($mapped);
            },
            doneToken: null,
        );
    }

    private function normalizeRequest(
        array|ChatRequest $request
    ): ChatRequest {
        return $request instanceof ChatRequest
            ? $request
            : ChatRequest::fromArray($request);
    }

    private function mapRequest(
        ChatRequest $request
    ): array {
        return $this->mapper->map(
            request: $request,
            defaultMaxTokens: (int)$this->config->option(
                'default_max_tokens',
                4096
            )
        );
    }

    private function endpoint(
        ProviderConfig $config,
        array $options
    ): string {
        return isset($options['endpoint'])
            ? (string)$options['endpoint']
            : $config->endpoint('chat');
    }

    private function mapResult(
        Response $response,
        string $provider
    ): ChatResult {
        $json = $response->jsonArray();

        if (($json['type'] ?? null) === 'error') {
            $error = is_array($json['error'] ?? null)
                ? $json['error']
                : [];

            throw new ProviderException(
                message: (string)(
                    $error['message']
                    ?? 'Anthropic request failed'
                ),
                provider: $provider,
                providerCode: isset($error['type'])
                    ? (string)$error['type']
                    : null,
                requestId: $response->requestId(),
                httpStatus: $response->status,
            );
        }

        $content = is_array($json['content'] ?? null)
            ? $json['content']
            : [];

        $text = '';
        $reasoning = '';
        $encryptedReasoning = null;
        $toolCalls = [];

        foreach ($content as $part) {
            if (!is_array($part)) {
                continue;
            }

            switch ($part['type'] ?? null) {
                case 'text':
                    $text .= (string)(
                        $part['text'] ?? ''
                    );
                    break;

                case 'thinking':
                    $reasoning .= (string)(
                        $part['thinking'] ?? ''
                    );

                    if (
                        is_string(
                            $part['signature'] ?? null
                        )
                    ) {
                        $encryptedReasoning =
                            $part['signature'];
                    }
                    break;

                case 'redacted_thinking':
                    if (
                        is_string($part['data'] ?? null)
                    ) {
                        $encryptedReasoning =
                            $part['data'];
                    }
                    break;

                case 'tool_use':
                    $input = is_array(
                        $part['input'] ?? null
                    )
                        ? $part['input']
                        : [];

                    $toolCalls[] = [
                        'id' => isset($part['id'])
                            ? (string)$part['id']
                            : null,
                        'type' => 'function',
                        'function' => [
                            'name' => (string)(
                                $part['name'] ?? ''
                            ),
                            'arguments' => json_encode(
                                $input,
                                JSON_THROW_ON_ERROR
                                | JSON_UNESCAPED_UNICODE
                                | JSON_UNESCAPED_SLASHES
                            ),
                        ],
                        'input' => $input,
                    ];
                    break;
            }
        }

        return new ChatResult(
            provider: $provider,
            text: $text,
            model: (string)($json['model'] ?? ''),
            providerRequestId:
            is_string($json['id'] ?? null)
                ? $json['id']
                : $response->requestId(),
            finishReason:
            is_string($json['stop_reason'] ?? null)
                ? $json['stop_reason']
                : null,
            usage: is_array($json['usage'] ?? null)
                ? Usage::fromAnthropic($json['usage'])
                : new Usage(),
            durationMs: $response->durationMs,
            reasoningText: $reasoning,
            encryptedReasoning: $encryptedReasoning,
            toolCalls: $toolCalls,
            rawMetadata: [
                'response' => $json,
                'headers' => $response->headers,
                'stop_sequence' =>
                    $json['stop_sequence'] ?? null,
            ],
        );
    }
}
