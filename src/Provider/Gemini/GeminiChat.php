<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\Gemini;

use LayBot\Ai\Config\ProviderConfig;
use LayBot\Ai\Contract\ChatClientInterface;
use LayBot\Ai\DTO\ChatRequest;
use LayBot\Ai\DTO\ChatResult;
use LayBot\Ai\DTO\ChatStreamResult;
use LayBot\Ai\DTO\Usage;
use LayBot\Ai\Exception\ProtocolException;
use LayBot\Ai\Exception\ProviderException;
use LayBot\Ai\Provider\Concerns\CompletionsApi;
use LayBot\Ai\Support\ChatRequestMode;
use LayBot\Ai\Support\ExceptionMapper;
use LayBot\Ai\Support\HttpRuntime;
use LayBot\Request\Contract\AsyncHandleInterface;
use LayBot\Request\DTO\Response;
use LayBot\Request\DTO\ResponseHead;
use LayBot\Request\DTO\StreamResult;

final class GeminiChat implements ChatClientInterface
{
    use CompletionsApi;

    private readonly HttpRuntime $runtime;

    private readonly GeminiRequestMapper $mapper;

    public function __construct(
        private readonly ProviderConfig $config
    ) {
        $this->runtime = new HttpRuntime($config);
        $this->mapper = new GeminiRequestMapper();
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

        $payload = $this->mapper->map($request);

        [$http, $httpOptions, $effective] =
            $this->runtime->prepare($options);

        $endpoint = $this->resolveEndpoint(
            config: $effective,
            endpointName: 'chat',
            model: $request->model,
            options: $options,
        );

        try {
            $response = $http->request(
                method: 'POST',
                path: $endpoint,
                options: array_merge(
                    $httpOptions,
                    ['json' => $payload]
                )
            );

            return $this->mapResult(
                response: $response,
                provider: $effective->name,
                requestedModel: $request->model,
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

        $payload = $this->mapper->map($request);

        [$http, $httpOptions, $effective] =
            $this->runtime->prepare($options);

        $endpoint = $this->resolveEndpoint(
            config: $effective,
            endpointName: 'chat',
            model: $request->model,
            options: $options,
        );

        return $http->requestAsync(
            method: 'POST',
            path: $endpoint,
            options: array_merge(
                $httpOptions,
                ['json' => $payload]
            ),
            onComplete: function (
                Response $response
            ) use (
                $effective,
                $request,
                $onComplete
            ): void {
                /*
                 * 不能捕获并吞掉用户回调异常。
                 * request-sdk 负责将回调异常转换为失败状态。
                 */
                $onComplete($this->mapResult(
                    response: $response,
                    provider: $effective->name,
                    requestedModel: $request->model,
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

        $payload = $this->mapper->map($request);

        [$http, $httpOptions, $effective] =
            $this->runtime->prepare($options);

        $endpoint = $this->resolveEndpoint(
            config: $effective,
            endpointName: 'chat_stream',
            model: $request->model,
            options: $options,
        );

        $httpOptions['query'] = array_replace(
            (array)($httpOptions['query'] ?? []),
            ['alt' => 'sse']
        );

        $state = new GeminiStreamState(
            provider: $effective->name,
            onEvent: $onEvent,
            model: $request->model,
        );

        try {
            $transportResult = $http->streamSse(
                method: 'POST',
                path: $endpoint,
                options: array_merge(
                    $httpOptions,
                    ['json' => $payload]
                ),
                onEvent: $state->consume(...),
                doneToken: null,
            );

            return $state->complete($transportResult);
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

        $payload = $this->mapper->map($request);

        [$http, $httpOptions, $effective] =
            $this->runtime->prepare($options);

        $endpoint = $this->resolveEndpoint(
            config: $effective,
            endpointName: 'chat_stream',
            model: $request->model,
            options: $options,
        );

        $httpOptions['query'] = array_replace(
            (array)($httpOptions['query'] ?? []),
            ['alt' => 'sse']
        );

        $state = new GeminiStreamState(
            provider: $effective->name,
            onEvent: $onEvent,
            model: $request->model,
        );

        return $http->streamSseAsync(
            method: 'POST',
            path: $endpoint,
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
                 * 不在这里捕获异常。
                 *
                 * 状态机异常或用户onComplete异常必须继续抛给
                 * request-sdk，使AsyncHandle进入FAILED。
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

    private function resolveEndpoint(
        ProviderConfig $config,
        string $endpointName,
        string $model,
        array $options
    ): string {
        $template = isset($options['endpoint'])
            ? trim((string)$options['endpoint'])
            : $config->endpoint($endpointName);

        if ($template === '') {
            throw new \InvalidArgumentException(
                'Gemini endpoint cannot be empty'
            );
        }

        return str_replace(
            '{model}',
            rawurlencode($model),
            $template
        );
    }

    private function mapResult(
        Response $response,
        string $provider,
        string $requestedModel
    ): ChatResult {
        $json = $response->jsonArray();

        if (is_array($json['error'] ?? null)) {
            $error = $json['error'];

            throw new ProviderException(
                message: (string)(
                    $error['message']
                    ?? 'Gemini request failed'
                ),
                provider: $provider,
                providerCode: isset($error['code'])
                    ? (string)$error['code']
                    : null,
                requestId: $response->requestId(),
                httpStatus: $response->status,
            );
        }

        $promptFeedback = is_array(
            $json['promptFeedback'] ?? null
        )
            ? $json['promptFeedback']
            : [];

        if (
            isset($promptFeedback['blockReason'])
            && $promptFeedback['blockReason'] !== ''
        ) {
            throw new ProviderException(
                message: 'Gemini prompt was blocked: '
                . (string)$promptFeedback['blockReason'],
                provider: $provider,
                providerCode:
                (string)$promptFeedback['blockReason'],
                requestId: $response->requestId(),
                httpStatus: $response->status,
            );
        }

        $candidate = $json['candidates'][0] ?? null;

        if (!is_array($candidate)) {
            throw new ProtocolException(
                'Gemini response has no candidates[0]'
            );
        }

        $content = is_array(
            $candidate['content'] ?? null
        )
            ? $candidate['content']
            : [];

        $parts = is_array($content['parts'] ?? null)
            ? $content['parts']
            : [];

        $text = '';
        $reasoning = '';
        $toolCalls = [];

        foreach ($parts as $part) {
            if (!is_array($part)) {
                continue;
            }

            if (is_string($part['text'] ?? null)) {
                if (($part['thought'] ?? false) === true) {
                    $reasoning .= $part['text'];
                } else {
                    $text .= $part['text'];
                }
            }

            if (is_array($part['functionCall'] ?? null)) {
                $functionCall = $part['functionCall'];

                $toolCalls[] = [
                    'id' => null,
                    'type' => 'function',
                    'function' => [
                        'name' => (string)(
                            $functionCall['name'] ?? ''
                        ),
                        'arguments' => json_encode(
                            $functionCall['args'] ?? [],
                            JSON_THROW_ON_ERROR
                            | JSON_UNESCAPED_UNICODE
                            | JSON_UNESCAPED_SLASHES
                        ),
                    ],
                    'input' => is_array(
                        $functionCall['args'] ?? null
                    )
                        ? $functionCall['args']
                        : [],
                ];
            }
        }

        return new ChatResult(
            provider: $provider,
            text: $text,
            model: is_string($json['modelVersion'] ?? null)
                ? $json['modelVersion']
                : $requestedModel,
            providerRequestId:
            $response->requestId(),
            finishReason:
            is_string(
                $candidate['finishReason'] ?? null
            )
                ? $candidate['finishReason']
                : null,
            usage: is_array(
                $json['usageMetadata'] ?? null
            )
                ? Usage::fromGemini(
                    $json['usageMetadata']
                )
                : new Usage(),
            durationMs: $response->durationMs,
            reasoningText: $reasoning,
            encryptedReasoning: null,
            toolCalls: $toolCalls,
            rawMetadata: [
                'response' => $json,
                'headers' => $response->headers,
                'safety_ratings' =>
                    $candidate['safetyRatings'] ?? [],
                'prompt_feedback' => $promptFeedback,
            ],
        );
    }
}
