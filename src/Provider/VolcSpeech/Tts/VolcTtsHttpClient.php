<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\VolcSpeech\Tts;

use LayBot\Ai\Config\ProviderConfig;
use LayBot\Ai\Contract\TtsClientInterface;
use LayBot\Ai\DTO\Tts\TtsRequest;
use LayBot\Ai\DTO\Tts\TtsResult;
use LayBot\Ai\Exception\ProtocolException;
use LayBot\Ai\Support\ExceptionMapper;
use LayBot\Ai\Support\HttpRuntime;
use LayBot\Request\Contract\AsyncHandleInterface;
use LayBot\Request\DTO\JsonLine;
use LayBot\Request\DTO\ResponseHead;
use LayBot\Request\DTO\SseEvent;
use LayBot\Request\DTO\StreamResult;
use LayBot\Request\Support\Header;

final class VolcTtsHttpClient implements
    TtsClientInterface
{
    private readonly HttpRuntime $runtime;

    public function __construct(
        private readonly ProviderConfig $config
    ) {
        $this->runtime = new HttpRuntime($config);
    }

    public function streamSse(
        array|TtsRequest $request,
        callable $onEvent,
        array $options = []
    ): TtsResult {
        $request = $this->resolveRequest(
            $request,
            $options
        );
        $clientRequestId = $request->effectiveRequestId();

        [$http, $httpOptions, $effective] =
            $this->prepareHttp(
                $request,
                $clientRequestId,
                $options,
                'sse'
            );
        $state = new VolcTtsPayloadState(
            provider: $effective->name,
            clientRequestId: $clientRequestId,
            onEvent: $onEvent,
        );

        try {
            $transport = $http->streamSse(
                method: 'POST',
                path: (string)(
                    $options['endpoint']
                    ?? $effective->endpoint('tts_sse')
                ),
                options: array_merge(
                    $httpOptions,
                    ['json' => $request->toPayload()]
                ),
                onEvent: function (
                    SseEvent $event
                ) use ($state): void {
                    if ($event->comment) {
                        return;
                    }

                    $providerEvent = $this->parseEventId(
                        $event->event
                    );

                    $payload = $this->decodePayload(
                        $event->data
                    );

                    $state->consume(
                        $providerEvent,
                        $payload
                    );
                },
                doneToken: null
            );

            return $state->complete($transport);
        } catch (\Throwable $error) {
            $mapped = ExceptionMapper::provider(
                $effective->name,
                $error,
                $state->receivedAudio()
            );

            $this->emitStateErrorSafely(
                $state,
                $mapped
            );

            throw $mapped;
        }
    }

    public function streamSseAsync(
        array|TtsRequest $request,
        callable $onEvent,
        callable $onComplete,
        callable $onError,
        array $options = []
    ): AsyncHandleInterface {
        $request = $this->resolveRequest(
            $request,
            $options
        );
        $clientRequestId = $request->effectiveRequestId();

        [$http, $httpOptions, $effective] =
            $this->prepareHttp(
                $request,
                $clientRequestId,
                $options,
                'sse'
            );

        $state = new VolcTtsPayloadState(
            provider: $effective->name,
            clientRequestId: $clientRequestId,
            onEvent: $onEvent,
        );

        return $http->streamSseAsync(
            method: 'POST',
            path: (string)(
                $options['endpoint']
                ?? $effective->endpoint('tts_sse')
            ),
            options: array_merge(
                $httpOptions,
                ['json' => $request->toPayload()]
            ),
            onOpen: static function (
                ResponseHead $head
            ) use ($state): void {
                $state->setResponseHead($head);
                $state->start();
            },
            onEvent: function (
                SseEvent $event
            ) use ($state): void {
                if ($event->comment) {
                    return;
                }

                $providerEvent = $this->parseEventId(
                    $event->event
                );

                $payload = $this->decodePayload(
                    $event->data
                );

                $state->consume(
                    $providerEvent,
                    $payload
                );
            },
            onComplete: static function (
                StreamResult $result
            ) use (
                $state,
                $onComplete
            ): void {
                /*
                 * 让状态机异常和用户完成回调异常继续传播给
                 * request-sdk，由 request-sdk 将 Handle 标记为 FAILED。
                 */
                $onComplete($state->complete($result));
            },
            onError: function (
                \Throwable $error
            ) use (
                $state,
                $effective,
                $onError
            ): void {
                $mapped = ExceptionMapper::provider(
                    $effective->name,
                    $error,
                    $state->receivedAudio()
                );

                $this->emitStateErrorSafely(
                    $state,
                    $mapped
                );
                $onError($mapped);
            },
            doneToken: null
        );
    }

    public function streamChunked(
        array|TtsRequest $request,
        callable $onEvent,
        array $options = []
    ): TtsResult {
        $request = $this->resolveRequest(
            $request,
            $options
        );
        $clientRequestId = $request->effectiveRequestId();

        [$http, $httpOptions, $effective] =
            $this->prepareHttp(
                $request,
                $clientRequestId,
                $options,
                'chunked'
            );

        $state = new VolcTtsPayloadState(
            provider: $effective->name,
            clientRequestId: $clientRequestId,
            onEvent: $onEvent,
        );

        try {
            $transport = $http->streamJsonLines(
                method: 'POST',
                path: (string)(
                    $options['endpoint']
                    ?? $effective->endpoint('tts_chunked')
                ),
                options: array_merge(
                    $httpOptions,
                    ['json' => $request->toPayload()]
                ),
                onLine: function (
                    JsonLine $line
                ) use (
                    $state,
                    $options
                ): void {
                    [$providerEvent, $payload] =
                        $this->normalizeJsonLine(
                            line: $line,
                            inferEventFromPayload: (bool)(
                                $options[
                                'infer_event_from_payload'
                                ] ?? false
                            ),
                        );

                    $state->consume(
                        $providerEvent,
                        $payload
                    );
                }
            );

            return $state->complete($transport);
        } catch (\Throwable $error) {
            $mapped = ExceptionMapper::provider(
                $effective->name,
                $error,
                $state->receivedAudio()
            );

            $this->emitStateErrorSafely(
                $state,
                $mapped
            );
            throw $mapped;
        }
    }

    public function streamChunkedAsync(
        array|TtsRequest $request,
        callable $onEvent,
        callable $onComplete,
        callable $onError,
        array $options = []
    ): AsyncHandleInterface {
        $request = $this->resolveRequest(
            $request,
            $options
        );
        $clientRequestId = $request->effectiveRequestId();

        [$http, $httpOptions, $effective] =
            $this->prepareHttp(
                $request,
                $clientRequestId,
                $options,
                'chunked'
            );

        $state = new VolcTtsPayloadState(
            provider: $effective->name,
            clientRequestId: $clientRequestId,
            onEvent: $onEvent,
        );

        return $http->streamJsonLinesAsync(
            method: 'POST',
            path: (string)(
                $options['endpoint']
                ?? $effective->endpoint('tts_chunked')
            ),
            options: array_merge(
                $httpOptions,
                ['json' => $request->toPayload()]
            ),
            onOpen: static function (
                ResponseHead $head
            ) use ($state): void {
                $state->setResponseHead($head);
                $state->start();
            },
            onLine: function (
                JsonLine $line
            ) use (
                $state,
                $options
            ): void {
                [$providerEvent, $payload] =
                    $this->normalizeJsonLine(
                        line: $line,
                        inferEventFromPayload: (bool)(
                            $options[
                            'infer_event_from_payload'
                            ] ?? false
                        ),
                    );

                $state->consume(
                    $providerEvent,
                    $payload
                );
            },
            onComplete: static function (
                StreamResult $result
            ) use (
                $state,
                $onComplete
            ): void {
                /*
                 * 让状态机异常和用户完成回调异常继续传播给
                 * request-sdk，由 request-sdk 将 Handle 标记为 FAILED。
                 */
                $onComplete($state->complete($result));
            },
            onError: function (
                \Throwable $error
            ) use (
                $state,
                $effective,
                $onError
            ): void {
                $mapped = ExceptionMapper::provider(
                    $effective->name,
                    $error,
                    $state->receivedAudio()
                );

                $this->emitStateErrorSafely(
                    $state,
                    $mapped
                );
                $onError($mapped);
            }
        );
    }

    /**
     * @return array{
     *     0:\LayBot\Request\Contract\ClientInterface,
     *     1:array<string,mixed>,
     *     2:ProviderConfig
     * }
     */
    private function prepareHttp(
        TtsRequest $request,
        string $clientRequestId,
        array $options,
        string $transport
    ): array {
        if (!in_array(
            $transport,
            ['sse', 'chunked'],
            true
        )) {
            throw new \InvalidArgumentException(
                "unsupported TTS HTTP transport: {$transport}"
            );
        }

        [$http, $httpOptions, $effective] =
            $this->runtime->prepare([
                ...$options,
                'retry' => false,
                'idempotent' => false,
            ]);

        $httpOptions['headers'] = Header::merge(
            (array)($httpOptions['headers'] ?? []),
            [
                'X-Api-Resource-Id' =>
                    (string)$request->resourceId,

                'X-Api-Request-Id' =>
                    $clientRequestId,

                'X-Control-Require-Usage-Tokens-Return' =>
                    (string)(
                        $options['usage_header_value']
                        ?? 'text_words'
                    ),

                'Accept' => $transport === 'sse'
                    ? 'text/event-stream'
                    : 'application/json',
            ]
        );

        $httpOptions['connect_timeout'] =
            (float)($options['connect_timeout'] ?? 10);

        $httpOptions['request_timeout'] =
            (float)($options['request_timeout'] ?? 0);

        $httpOptions['idle_timeout'] =
            (float)($options['idle_timeout'] ?? 180);

        $httpOptions['max_response_bytes'] =
            (int)(
                $options['max_response_bytes']
                ?? 268_435_456
            );

        return [$http, $httpOptions, $effective];
    }
    private function resolveRequest(
        array|TtsRequest $request,
        array $options
    ): TtsRequest {
        $request = $this->normalizeRequest($request);

        $effective = $this->config->withOverrides(
            $options
        );

        $resourceId = $effective->option(
            'tts_resource_id'
        );

        $model = $effective->option(
            'tts_model'
        );

        return $request->withDefaults(
            resourceId: is_string($resourceId)
                ? $resourceId
                : null,
            model: is_string($model)
                ? $model
                : null,
        );
    }


    private function normalizeRequest(
        array|TtsRequest $request
    ): TtsRequest {
        return $request instanceof TtsRequest
            ? $request
            : TtsRequest::fromArray($request);
    }

    private function parseEventId(
        ?string $event
    ): int {
        if (
            $event === null
            || !preg_match('/^-?\d+$/', trim($event))
        ) {
            throw new ProtocolException(
                'Volcengine TTS SSE event ID is missing or invalid'
            );
        }

        return (int)$event;
    }

    /**
     * @return array<string,mixed>
     */
    private function decodePayload(
        string $data
    ): array {
        try {
            $payload = json_decode(
                $data,
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (\JsonException $error) {
            throw new ProtocolException(
                'invalid Volcengine TTS JSON payload: '
                . $error->getMessage(),
                previous: $error
            );
        }

        if (!is_array($payload)) {
            throw new ProtocolException(
                'Volcengine TTS payload must be an object'
            );
        }

        return $payload;
    }

    /**
     * @return array{0:int,1:array<string,mixed>}
     */
    private function normalizeJsonLine(
        JsonLine $line,
        bool $inferEventFromPayload = false
    ): array {
        if (!is_array($line->value)) {
            throw new ProtocolException(
                "TTS JSON line {$line->number} must be an object"
            );
        }

        $value = $line->value;

        $event = $value['event']
            ?? $value['event_type']
            ?? null;

        $payload = is_array($value['payload'] ?? null)
            ? $value['payload']
            : $value;

        unset(
            $payload['event'],
            $payload['event_type']
        );

        if ($event !== null) {
            if (
                !is_int($event)
                && preg_match(
                    '/^-?\d+$/',
                    (string)$event
                ) !== 1
            ) {
                throw new ProtocolException(
                    "invalid TTS event in JSON line {$line->number}"
                );
            }

            return [
                (int)$event,
                $payload,
            ];
        }

        if (!$inferEventFromPayload) {
            throw new ProtocolException(
                "TTS JSON line {$line->number} has no event ID; "
                . 'set infer_event_from_payload=true only for '
                . 'a verified compatible endpoint'
            );
        }

        if (is_string($payload['data'] ?? null)) {
            return [
                VolcTtsPayloadState::EVENT_AUDIO,
                $payload,
            ];
        }

        if (is_array($payload['sentence'] ?? null)) {
            return [
                VolcTtsPayloadState::EVENT_SENTENCE_END,
                $payload,
            ];
        }

        if (
            (int)($payload['code'] ?? 0)
            === 20_000_000
        ) {
            return [
                VolcTtsPayloadState::EVENT_SESSION_FINISHED,
                $payload,
            ];
        }

        throw new ProtocolException(
            "cannot infer TTS event in JSON line {$line->number}"
        );
    }

    private function emitStateErrorSafely(
        VolcTtsPayloadState $state,
        \Throwable $error
    ): void {
        try {
            $state->emitError($error);
        } catch (\Throwable) {
            /*
             * ERROR 事件回调异常不能覆盖原始异常。
             */
        }
    }

}
