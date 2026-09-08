<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\OpenAI;

use LayBot\Ai\Config\ProviderConfig;
use LayBot\Ai\Contract\ResponsesClientInterface;
use LayBot\Ai\DTO\ResponsesResult;
use LayBot\Ai\DTO\ResponsesStreamResult;
use LayBot\Ai\DTO\Usage;
use LayBot\Ai\Exception\ProtocolException;
use LayBot\Ai\Support\ExceptionMapper;
use LayBot\Ai\Support\HttpRuntime;
use LayBot\Request\Contract\AsyncHandleInterface;
use LayBot\Request\DTO\Response;
use LayBot\Request\DTO\ResponseHead;
use LayBot\Request\DTO\StreamResult;

final class OpenAIResponsesClient implements
    ResponsesClientInterface
{
    private readonly HttpRuntime $runtime;

    public function __construct(
        private readonly ProviderConfig $config
    ) {
        $this->runtime = new HttpRuntime($config);
    }

    public function create(
        array $request,
        array $options = []
    ): ResponsesResult {
        $this->validate($request);

        $payload = $request;
        $payload['stream'] = false;

        [$http, $httpOptions, $effective] =
            $this->runtime->prepare($options);

        $endpoint = isset($options['endpoint'])
            ? (string)$options['endpoint']
            : (
                $effective->endpoints['responses']
                ?? '/v1/responses'
            );

        $startedAt = hrtime(true);

        try {
            $response = $http->request(
                'POST',
                $endpoint,
                array_merge(
                    $httpOptions,
                    ['json' => $payload]
                )
            );

            return $this->mapResult(
                $response,
                $effective->name,
                (hrtime(true) - $startedAt) / 1_000_000
            );
        } catch (\Throwable $error) {
            throw ExceptionMapper::provider(
                $effective->name,
                $error
            );
        }
    }

    public function stream(
        array $request,
        callable $onEvent,
        array $options = []
    ): ResponsesStreamResult {
        $this->validate($request);

        $payload = $request;
        $payload['stream'] = true;

        [$http, $httpOptions, $effective] =
            $this->runtime->prepare($options);

        $endpoint = isset($options['endpoint'])
            ? (string)$options['endpoint']
            : (
                $effective->endpoints['responses']
                ?? '/v1/responses'
            );

        $state = new OpenAIResponsesStreamState(
            $effective->name,
            $onEvent
        );

        try {
            $transport = $http->streamSse(
                method: 'POST',
                path: $endpoint,
                options: array_merge(
                    $httpOptions,
                    ['json' => $payload]
                ),
                onEvent: $state->consume(...),

                /*
                 * Responses 主要依据 response.completed /
                 * response.incomplete 判断完成。
                 *
                 * 兼容服务端额外发送 [DONE]。
                 */
                doneToken: '[DONE]'
            );

            return $state->complete($transport);
        } catch (\Throwable $error) {
            $mapped = ExceptionMapper::provider(
                $effective->name,
                $error,
                $state->receivedAnyDelta()
            );

            $this->emitStateErrorSafely(
                $state,
                $mapped
            );

            throw $mapped;
        }
    }

    public function streamAsync(
        array $request,
        callable $onEvent,
        callable $onComplete,
        callable $onError,
        array $options = []
    ): AsyncHandleInterface {
        $this->validate($request);

        $payload = $request;
        $payload['stream'] = true;

        [$http, $httpOptions, $effective] =
            $this->runtime->prepare($options);

        $endpoint = isset($options['endpoint'])
            ? (string)$options['endpoint']
            : (
                $effective->endpoints['responses']
                ?? '/v1/responses'
            );

        $state = new OpenAIResponsesStreamState(
            $effective->name,
            $onEvent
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
                 * 不能在此吞掉状态机异常或用户回调异常。
                 * request-sdk 会将 AsyncHandle 标记为 FAILED，
                 * 并进入下面的 onError。
                 */
                $onComplete($state->complete($result));
            },
            onError: function (
                \Throwable $error
            ) use (
                $state,
                $onError,
                $effective
            ): void {
                $mapped = ExceptionMapper::provider(
                    $effective->name,
                    $error,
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

    private function validate(array $request): void
    {
        if (
            !isset($request['model'])
            || trim((string)$request['model']) === ''
        ) {
            throw new \InvalidArgumentException(
                'Responses model is required'
            );
        }

        if (
            !array_key_exists('input', $request)
            && !array_key_exists(
                'previous_response_id',
                $request
            )
        ) {
            throw new \InvalidArgumentException(
                'Responses input or previous_response_id is required'
            );
        }
    }

    private function mapResult(
        Response $response,
        string $provider,
        float $durationMs
    ): ResponsesResult {
        $json = $response->jsonArray();

        if (!is_string($json['id'] ?? null)) {
            throw new ProtocolException(
                'Responses response has no id'
            );
        }

        $output = is_array($json['output'] ?? null)
            ? $json['output']
            : [];

        $status = is_string($json['status'] ?? null)
            ? $json['status']
            : 'unknown';

        return new ResponsesResult(
            provider: $provider,
            id: $json['id'],
            model: is_string($json['model'] ?? null)
                ? $json['model']
                : '',
            status: $status,
            text: $this->extractOutputText($output),
            usage: is_array($json['usage'] ?? null)
                ? Usage::fromResponses($json['usage'])
                : new Usage(),
            durationMs: $durationMs,
            completed: $status === 'completed',
            output: $output,
            rawMetadata: [
                'response' => $json,
                'headers' => $response->headers,
            ],
        );
    }

    /**
     * @param list<mixed> $output
     */
    private function extractOutputText(array $output): string
    {
        $text = '';

        foreach ($output as $item) {
            if (!is_array($item)) {
                continue;
            }

            $content = $item['content'] ?? [];

            if (!is_array($content)) {
                continue;
            }

            foreach ($content as $part) {
                if (
                    is_array($part)
                    && ($part['type'] ?? null)
                    === 'output_text'
                    && is_string($part['text'] ?? null)
                ) {
                    $text .= $part['text'];
                }
            }
        }

        return $text;
    }

    private function emitStateErrorSafely(
        OpenAIResponsesStreamState $state,
        \Throwable $error
    ): void {
        try {
            $state->emitError($error);
        } catch (\Throwable) {
            /*
             * ERROR 事件回调失败不能覆盖原始异常。
             */
        }
    }

}
