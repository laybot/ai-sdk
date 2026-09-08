<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\VolcSpeech\Asr;

use LayBot\Ai\Config\ProviderConfig;
use LayBot\Ai\Contract\AsrClientInterface;
use LayBot\Ai\DTO\Asr\AucRequest;
use LayBot\Ai\DTO\Asr\AucResult;
use LayBot\Ai\DTO\Asr\AucSubmitResult;
use LayBot\Ai\Support\ExceptionMapper;
use LayBot\Ai\Support\HttpRuntime;
use LayBot\Request\Support\Header;

final class VolcAucClient implements AsrClientInterface
{
    private readonly HttpRuntime $runtime;
    private readonly VolcAucResponseMapper $mapper;

    public function __construct(
        private readonly ProviderConfig $config
    ) {
        $this->runtime = new HttpRuntime($config);
        $this->mapper = new VolcAucResponseMapper();
    }

    public function submit(
        array|AucRequest $request,
        array $options = []
    ): AucSubmitResult {
        $request = $this->normalizeRequest(
            $request,
            $options
        );
        $requestId = $request->effectiveRequestId();

        [$http, $httpOptions, $effective] =
            $this->prepare(
                resourceId: $request->resourceId,
                requestId: $requestId,
                options: [
                    ...$options,
                    'retry' => false,
                    'idempotent' => false,
                ],
                includeSequence: true
            );

        try {
            $response = $http->request(
                'POST',
                (string)(
                    $options['endpoint']
                    ?? $effective->endpoint('auc_submit')
                ),
                array_merge(
                    $httpOptions,
                    ['json' => $request->toPayload()]
                )
            );

            return $this->mapper->submit(
                response: $response,
                requestId: $requestId,
                resourceId: $request->resourceId,
                provider: $effective->name
            );
        } catch (\Throwable $error) {
            throw ExceptionMapper::provider(
                $effective->name,
                $error
            );
        }
    }

    public function query(
        string $taskId,
        string $resourceId = 'volc.seedasr.auc',
        array $options = []
    ): AucResult {
        if (trim($taskId) === '') {
            throw new \InvalidArgumentException(
                'AUC task ID is required'
            );
        }

        [$http, $httpOptions, $effective] =
            $this->prepare(
                resourceId: $resourceId,
                requestId: $taskId,
                options: [
                    ...$options,

                    /*
                     * Query 是业务幂等的，但只有调用方显式提供
                     * retry 策略时才透明重试。
                     */
                    'retry' => $options['retry'] ?? false,
                    'idempotent' => true,
                ],
                includeSequence: false
            );

        try {
            $response = $http->request(
                'POST',
                (string)(
                    $options['endpoint']
                    ?? $effective->endpoint('auc_query')
                ),
                array_merge(
                    $httpOptions,
                    [
                        'body' => '{}',
                        'headers' => Header::merge(
                            (array)(
                                $httpOptions['headers']
                                ?? []
                            ),
                            [
                                'Content-Type' =>
                                    'application/json',
                            ]
                        ),
                    ]
                )
            );

            return $this->mapper->result(
                response: $response,
                taskId: $taskId,
                resourceId: $resourceId,
                provider: $effective->name
            );
        } catch (\Throwable $error) {
            throw ExceptionMapper::provider(
                $effective->name,
                $error
            );
        }
    }

    public function recognizeFlash(
        array|AucRequest $request,
        array $options = []
    ): AucResult {
        $request = $this->normalizeRequest(
            $request,
            $options
        );

        $resourceId = (string)(
            $options['resource_id']
            ?? 'volc.bigasr.auc_turbo'
        );

        $requestId = $request->effectiveRequestId();

        [$http, $httpOptions, $effective] =
            $this->prepare(
                resourceId: $resourceId,
                requestId: $requestId,
                options: [
                    ...$options,
                    'retry' => false,
                    'idempotent' => false,
                ],
                includeSequence: true
            );

        try {
            $response = $http->request(
                'POST',
                (string)(
                    $options['endpoint']
                    ?? $effective->endpoint('auc_flash')
                ),
                array_merge(
                    $httpOptions,
                    ['json' => $request->toPayload()]
                )
            );

            return $this->mapper->result(
                response: $response,
                taskId: $requestId,
                resourceId: $resourceId,
                provider: $effective->name
            );
        } catch (\Throwable $error) {
            throw ExceptionMapper::provider(
                $effective->name,
                $error
            );
        }
    }

    /**
     * @return array{
     *     0:\LayBot\Request\Contract\ClientInterface,
     *     1:array<string,mixed>,
     *     2:ProviderConfig
     * }
     */
    private function prepare(
        string $resourceId,
        string $requestId,
        array $options,
        bool $includeSequence
    ): array {
        [$http, $httpOptions, $effective] =
            $this->runtime->prepare($options);

        $headers = [
            'X-Api-Resource-Id' => $resourceId,
            'X-Api-Request-Id' => $requestId,
        ];

        if ($includeSequence) {
            $headers['X-Api-Sequence'] = '-1';
        }

        $httpOptions['headers'] = Header::merge(
            (array)($httpOptions['headers'] ?? []),
            $headers
        );

        return [$http, $httpOptions, $effective];
    }

    private function normalizeRequest(
        array|AucRequest $request,
        array $options = []
    ): AucRequest {
        if ($request instanceof AucRequest) {
            return $request;
        }

        if (
            !array_key_exists('resource_id', $request)
            && !array_key_exists('resourceId', $request)
        ) {
            $effective = $this->config->withOverrides(
                $options
            );

            $resourceId = $effective->option(
                'auc_resource_id'
            );

            if (
                is_string($resourceId)
                && trim($resourceId) !== ''
            ) {
                $request['resource_id'] =
                    trim($resourceId);
            }
        }

        return AucRequest::fromArray($request);
    }

}
