<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\OpenAICompatible;

use LayBot\Ai\Config\ProviderConfig;
use LayBot\Ai\Contract\ChatClientInterface;
use LayBot\Ai\DTO\ChatRequest;
use LayBot\Ai\DTO\ChatResult;
use LayBot\Ai\DTO\ChatStreamResult;
use LayBot\Ai\DTO\Usage;
use LayBot\Ai\Exception\ProtocolException;
use LayBot\Ai\Exception\ProviderException;
use LayBot\Ai\Exception\ValidationException;
use LayBot\Ai\Provider\Concerns\CompletionsApi;
use LayBot\Ai\Support\ChatRequestMode;
use LayBot\Ai\Support\ExceptionMapper;
use LayBot\Ai\Support\HttpRuntime;
use LayBot\Request\Contract\AsyncHandleInterface;
use LayBot\Request\DTO\Response;
use LayBot\Request\DTO\ResponseHead;
use LayBot\Request\DTO\StreamResult;

final class OpenAICompatibleChat implements
    ChatClientInterface
{
    use CompletionsApi;

    private readonly HttpRuntime $runtime;

    public function __construct(
        private readonly ProviderConfig $config
    ) {
        $this->runtime = new HttpRuntime($config);
    }

    /**
     * 明确的同步非流式调用。
     *
     * 如果 request.stream=true，将抛出 ValidationException。
     */
    public function create(
        array|ChatRequest $request,
        array $options = []
    ): ChatResult {
        $request = $this->normalizeRequest($request);

        ChatRequestMode::assertNonStreaming(
            $request,
            'create'
        );

        $payload = $this->preparePayload(
            $request->toArray(),
            false
        );

        [$http, $httpOptions, $effective] =
            $this->runtime->prepare($options);

        $endpoint = $this->resolveEndpoint(
            $effective,
            $options
        );

        $startedAt = hrtime(true);

        try {
            $response = $http->request(
                method: 'POST',
                path: $endpoint,
                options: array_merge(
                    $httpOptions,
                    [
                        'json' => $payload,
                    ]
                )
            );

            return $this->mapResult(
                response: $response,
                provider: $effective->name,
                durationMs: self::elapsedMs($startedAt)
            );
        } catch (\Throwable $error) {
            throw ExceptionMapper::provider(
                provider: $effective->name,
                error: $error
            );
        }
    }

    /**
     * 明确的异步非流式调用。
     *
     * 只能在有效的 Workerman/Webman 事件循环中使用。
     *
     * @param callable(ChatResult):void $onComplete
     * @param callable(\Throwable):void $onError
     */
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

        $payload = $this->preparePayload(
            $request->toArray(),
            false
        );

        [$http, $httpOptions, $effective] =
            $this->runtime->prepare($options);

        $endpoint = $this->resolveEndpoint(
            $effective,
            $options
        );

        $startedAt = hrtime(true);

        return $http->requestAsync(
            method: 'POST',
            path: $endpoint,
            options: array_merge(
                $httpOptions,
                [
                    'json' => $payload,
                ]
            ),
            onComplete: function (
                Response $response
            ) use (
                $effective,
                $startedAt,
                $onComplete
            ): void {
                /*
                 * 这里不捕获 $onComplete 抛出的异常。
                 *
                 * request-sdk 会负责：
                 *
                 * 1. 将 AsyncHandle 标记为 FAILED；
                 * 2. 包装为 StreamCallbackException；
                 * 3. 调用下面的 onError。
                 */
                $onComplete($this->mapResult(
                    response: $response,
                    provider: $effective->name,
                    durationMs: self::elapsedMs(
                        $startedAt
                    )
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
                    error: $error
                ));
            }
        );
    }

    /**
     * 明确的同步阻塞流式调用。
     *
     * request.stream 未设置或为 true 时允许调用。
     * request.stream=false 时抛出 ValidationException。
     *
     * @param callable(\LayBot\Ai\DTO\StreamEvent):void $onEvent
     */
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

        $payload = $this->preparePayload(
            $request->toArray(),
            true
        );

        [$http, $httpOptions, $effective] =
            $this->runtime->prepare($options);

        $endpoint = $this->resolveEndpoint(
            $effective,
            $options
        );

        $state = OpenAIStreamState::create(
            provider: $effective->name,
            requireDoneToken: $this->requireDoneToken(
                $effective,
                $options
            ),
            requireFinishReason: $this->requireFinishReason(
                $effective,
                $options
            ),
            onEvent: $onEvent
        );

        try {
            /*
             * 同步流式接口没有独立的 onOpen 回调，
             * 因此在发起请求前发送统一 START 事件。
             */
            $state->start();

            $transportResult = $http->streamSse(
                method: 'POST',
                path: $endpoint,
                options: array_merge(
                    $httpOptions,
                    [
                        'json' => $payload,
                    ]
                ),
                onEvent: $state->consume(...),
                doneToken: '[DONE]'
            );

            return $state->complete(
                $transportResult
            );
        } catch (\Throwable $error) {
            $mapped = ExceptionMapper::provider(
                provider: $effective->name,
                error: $error,
                partialOutputReceived:
                $state->receivedAnyDelta()
            );

            $this->emitStateErrorSafely(
                $state,
                $mapped
            );

            throw $mapped;
        }
    }

    /**
     * 明确的 Webman/Workerman 异步流式调用。
     *
     * request.stream 未设置或为 true 时允许调用。
     * request.stream=false 时抛出 ValidationException。
     *
     * @param callable(\LayBot\Ai\DTO\StreamEvent):void $onEvent
     * @param callable(ChatStreamResult):void $onComplete
     * @param callable(\Throwable):void $onError
     */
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

        $payload = $this->preparePayload(
            $request->toArray(),
            true
        );

        [$http, $httpOptions, $effective] =
            $this->runtime->prepare($options);

        $endpoint = $this->resolveEndpoint(
            $effective,
            $options
        );

        $state = OpenAIStreamState::create(
            provider: $effective->name,
            requireDoneToken: $this->requireDoneToken(
                $effective,
                $options
            ),
            requireFinishReason: $this->requireFinishReason(
                $effective,
                $options
            ),
            onEvent: $onEvent
        );

        return $http->streamSseAsync(
            method: 'POST',
            path: $endpoint,
            options: array_merge(
                $httpOptions,
                [
                    'json' => $payload,
                ]
            ),
            onOpen: static function (
                ResponseHead $head
            ) use ($state): void {
                $state->setResponseHead($head);
                $state->start();
            },
            onEvent: $state->consume(...),
            onComplete: static function (
                StreamResult $result
            ) use (
                $state,
                $onComplete
            ): void {
                /*
                 * 不在这里捕获状态机或用户回调异常。
                 *
                 * 如果 state->complete() 或 $onComplete()
                 * 抛出异常，request-sdk 会：
                 *
                 * 1. 将 AsyncHandle 标记为 FAILED；
                 * 2. 调用下面的 onError。
                 */
                $onComplete(
                    $state->complete($result)
                );
            },
            onError: function (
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
                    $state->receivedAnyDelta()
                );

                if (!$state->finished()) {
                    $this->emitStateErrorSafely(
                        $state,
                        $mapped
                    );
                }

                $onError($mapped);
            },
            doneToken: '[DONE]'
        );
    }

    /**
     * 将数组请求转换为统一 ChatRequest。
     */
    private function normalizeRequest(
        array|ChatRequest $request
    ): ChatRequest {
        return $request instanceof ChatRequest
            ? $request
            : ChatRequest::fromArray($request);
    }

    /**
     * 生成最终发送给 OpenAI-Compatible 接口的请求体。
     *
     * stream 参数已经由公开方法完成一致性校验，
     * 此处只负责生成最终供应商请求。
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private function preparePayload(
        array $payload,
        bool $stream
    ): array {
        $payload['stream'] = $stream;

        if (
            array_key_exists('n', $payload)
            && (int)$payload['n'] !== 1
        ) {
            throw new ValidationException(
                'unified ChatResult currently supports n=1 only'
            );
        }

        /*
         * LayBot 是与 OpenAI、Ark 等同级的供应商，
                 * 但其聚合协议需要 capability=chat。
                 */
        if ($this->config->driver === 'laybot') {
            $payload['capability'] = 'chat';
        } else {
            unset($payload['capability']);
        }

        if (!$stream) {
            /*
             * 非流式请求不应携带 stream_options。
             */
            unset($payload['stream_options']);

            return $payload;
        }

        /*
         * 调用方显式传入 stream_options 时原样保留。
         *
         * 只有已经确认支持该字段的 OpenAI 和 Ark，
         * 才默认请求最终 Usage。
         *
         * 不向 DeepSeek、Qwen、xAI、Groq 或自定义兼容服务
         * 强制添加 stream_options。
         */
        if (
            !isset($payload['stream_options'])
            && in_array(
                $this->config->driver,
                ['openai', 'ark'],
                true
            )
        ) {
            $payload['stream_options'] = [
                'include_usage' => true,
            ];
        }

        return $payload;
    }

    /**
     * 解析 Chat Endpoint。
     *
     * 单次调用允许覆盖 endpoint，但不能修改 driver。
     *
     * @param array<string,mixed> $options
     */
    private function resolveEndpoint(
        ProviderConfig $effective,
        array $options
    ): string {
        if (array_key_exists('endpoint', $options)) {
            $endpoint = trim(
                (string)$options['endpoint']
            );

            if ($endpoint === '') {
                throw new \InvalidArgumentException(
                    'chat endpoint cannot be empty'
                );
            }

            return $endpoint;
        }

        return $effective->endpoint('chat');
    }

    /**
     * OpenAI-Compatible SSE 是否必须收到 [DONE]。
     *
     * @param array<string,mixed> $options
     */
    private function requireDoneToken(
        ProviderConfig $effective,
        array $options
    ): bool {
        if (
            array_key_exists(
                'require_done_token',
                $options
            )
        ) {
            if (!is_bool(
                $options['require_done_token']
            )) {
                throw new \InvalidArgumentException(
                    'require_done_token must be boolean'
                );
            }

            return $options['require_done_token'];
        }

        return (bool)$effective->option(
            'require_done_token',
            true
        );
    }

    private function requireFinishReason(
        ProviderConfig $effective,
        array $options
    ): bool {
        if (
            array_key_exists(
                'require_finish_reason',
                $options
            )
        ) {
            if (!is_bool(
                $options['require_finish_reason']
            )) {
                throw new \InvalidArgumentException(
                    'require_finish_reason must be boolean'
                );
            }

            return $options['require_finish_reason'];
        }

        return (bool)$effective->option(
            'require_finish_reason',
            true
        );
    }

    /**
     * 将非流式 OpenAI-Compatible 响应转换为统一结果。
     */
    private function mapResult(
        Response $response,
        string $provider,
        float $durationMs
    ): ChatResult {
        $json = $response->jsonArray();

        /*
         * 某些兼容网关可能在 HTTP 2xx 中返回 error 对象。
         */
        if (is_array($json['error'] ?? null)) {
            $error = $json['error'];

            throw new ProviderException(
                message: (string)(
                    $error['message']
                    ?? 'provider returned an error response'
                ),
                provider: $provider,
                providerCode: isset($error['code'])
                    ? (string)$error['code']
                    : null,
                requestId: is_string($json['id'] ?? null)
                    ? $json['id']
                    : $response->requestId(),
                httpStatus: $response->status,
                retryable: false,
                possiblyCharged:
                is_string($json['id'] ?? null)
                || $response->requestId() !== null,
            );
        }

        $choice = $json['choices'][0] ?? null;

        if (!is_array($choice)) {
            throw new ProtocolException(
                'provider response has no choices[0]'
            );
        }

        $message = $choice['message'] ?? null;

        if (!is_array($message)) {
            throw new ProtocolException(
                'provider response has no choices[0].message'
            );
        }

        $content = $message['content'] ?? '';

        if (!is_string($content)) {
            throw new ProtocolException(
                'provider message content must be a string or null'
            );
        }

        $usage = is_array($json['usage'] ?? null)
            ? Usage::fromOpenAi($json['usage'])
            : new Usage();

        $reasoning = $message['reasoning_content']
            ?? $message['reasoning']
            ?? '';

        if (!is_string($reasoning)) {
            $reasoning = '';
        }

        $encryptedReasoning =
            $message['encrypted_content'] ?? null;

        if (!is_string($encryptedReasoning)) {
            $encryptedReasoning = null;
        }

        $toolCalls = is_array(
            $message['tool_calls'] ?? null
        )
            ? array_values($message['tool_calls'])
            : [];

        return new ChatResult(
            provider: $provider,
            text: (string)$content,
            model: is_string($json['model'] ?? null)
                ? $json['model']
                : '',
            providerRequestId:
            is_string($json['id'] ?? null)
                ? $json['id']
                : $response->requestId(),
            finishReason:
            is_string(
                $choice['finish_reason'] ?? null
            )
                ? $choice['finish_reason']
                : null,
            usage: $usage,
            durationMs: $durationMs,
            reasoningText: $reasoning,
            encryptedReasoning:
            $encryptedReasoning,
            toolCalls: $toolCalls,
            rawMetadata: [
                'response' => $json,
                'headers' => $response->headers,

                /*
                 * Ark 特有字段。
                 */
                'service_status' =>
                    $json['service_status'] ?? null,

                'service_tier' =>
                    $json['service_tier'] ?? null,

                'moderation_hit_type' =>
                    $choice['moderation_hit_type']
                    ?? null,
            ],
        );
    }

    /**
     * ERROR 事件只是高级事件通知。
     *
     * 如果用户的 onEvent 本身抛出了异常，再向同一个
     * onEvent 发送 ERROR 可能再次抛错，因此这里不能让它
     * 覆盖原始 ProviderException。
     */
    private function emitStateErrorSafely(
        OpenAIStreamState $state,
        \Throwable $error
    ): void {
        try {
            $state->emitError($error);
        } catch (\Throwable) {
            // 保留原始错误，不用回调异常覆盖它。
        }
    }

    private static function elapsedMs(
        int $startedAt
    ): float {
        return (hrtime(true) - $startedAt)
            / 1_000_000;
    }
}
