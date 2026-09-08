<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\VolcSpeech\Tts;

use LayBot\Ai\Config\ProviderConfig;
use LayBot\Ai\Contract\BidirectionalTtsConnectionInterface;
use LayBot\Ai\Contract\BidirectionalTtsListenerInterface;
use LayBot\Ai\DTO\Tts\BidirectionalTtsConnectionRequest;
use LayBot\Ai\Exception\ConfigurationException;
use LayBot\Ai\Protocol\VolcTtsV3\VolcV3FrameCodec;
use LayBot\Request\DTO\WebSocketRequest;
use LayBot\Request\Support\Header;

final class VolcBidirectionalTtsClient
{
    public function __construct(
        private readonly ProviderConfig $config
    ) {
    }

    public function connectAsync(
        array|BidirectionalTtsConnectionRequest $request,
        BidirectionalTtsListenerInterface $listener,
        array $options = []
    ): BidirectionalTtsConnectionInterface {
        $request = $request instanceof
        BidirectionalTtsConnectionRequest
            ? $request
            : BidirectionalTtsConnectionRequest::fromArray(
                $request
            );

        $effective = $this->config->withOverrides(
            $options
        );

        $request = $request->withDefaultResourceId(
            is_string(
                $effective->option('tts_resource_id')
            )
                ? $effective->option('tts_resource_id')
                : null
        );

        if ($effective->apiKey === null) {
            throw new ConfigurationException(
                'VolcSpeech API Key is required'
            );
        }

        $connectId = $request->effectiveConnectId();

        $headers = Header::merge(
            [
                'X-Api-Key' => $effective->apiKey,
                'X-Api-Resource-Id' =>
                    $request->resourceId,
                'X-Api-Connect-Id' => $connectId,
                'X-Control-Require-Usage-Tokens-Return' =>
                    (string)(
                        $options['usage_header_value']
                        ?? '*'
                    ),
            ],
            $effective->headers,
            (array)($options['headers'] ?? [])
        );

        $requestClient =
            $effective->requestClientFactory->create(
                $effective
            );

        $endpoint = $this->resolveEndpoint(
            $effective,
            $options
        );

        $codec = new VolcV3FrameCodec(
            maxPayloadBytes: (int)(
                $options['max_payload_bytes']
                ?? $request->maxMessageBytes
            ),
            maxInflatedBytes: (int)(
                $options['max_inflated_bytes']
                ?? 67_108_864
            )
        );

        $connection =
            new VolcBidirectionalTtsConnection(
                providerName: $effective->name,
                id: $connectId,
                codec: $codec,
                listener: $listener,
                defaultModel: is_string(
                    $effective->option('tts_model')
                )
                    ? $effective->option('tts_model')
                    : null,
            );

        try {
            $native = $requestClient
                ->connectWebSocketAsync(
                    new WebSocketRequest(
                        url: $endpoint,
                        headers: $headers,

                        /*
                         * Header 已经注册到 RequestClient，
                         * connectWebSocketAsync 会合并进去。
                         */
                        verify: $effective->verifyTls,
                        connectTimeout:
                        $request->connectTimeout,
                        idleTimeout:
                        $request->idleTimeout,
                        pingInterval:
                        $request->pingInterval,
                        closeTimeout:
                        $request->closeTimeout,
                        maxMessageBytes:
                        $request->maxMessageBytes,
                        lowWaterMark:
                        $request->lowWaterMark,
                        highWaterMark:
                        $request->highWaterMark,
                        hardBufferLimit:
                        $request->hardBufferLimit,
                        proxy: array_key_exists('proxy', $options)
                            ? (
                            $options['proxy'] === null
                                ? null
                                : (string)$options['proxy']
                            )
                            : $effective->proxy,

                        /*
                         * resolveEndpoint默认基于effective base_uri
                         * 生成同源WSS地址。
                         */
                        allowCrossOrigin: (bool)(
                            $options[
                            'allow_cross_origin'
                            ] ?? false
                        ),
                        forwardCrossOriginCredentials:
                        (bool)(
                            $options[
                            'forward_cross_origin_credentials'
                            ] ?? false
                        ),
                    ),
                    $connection
                );

            $connection->attachNative($native);
        } catch (\Throwable $error) {
            $connection->notifyError($error);
            throw $error;
        }

        return $connection;
    }

    private function resolveEndpoint(
        ProviderConfig $config,
        array $options
    ): string {
        if (
            isset($options['endpoint'])
            && trim((string)$options['endpoint']) !== ''
        ) {
            $endpoint = (string)$options['endpoint'];

            if (preg_match('#^wss?://#i', $endpoint)) {
                return $endpoint;
            }

            return $this->webSocketBase(
                    $config->baseUri
                ) . '/' . ltrim($endpoint, '/');
        }

        $configured = $config->endpoints[
        'tts_bidirectional'
        ] ?? null;

        $path = '/api/v3/tts/bidirection';

        if (
            is_string($configured)
            && $configured !== ''
        ) {
            if (preg_match(
                '#^wss?://#i',
                $configured
            )) {
                return $configured;
            }

            $path = $configured;
        }

        return $this->webSocketBase(
                $config->baseUri
            ) . '/' . ltrim($path, '/');
    }

    private function webSocketBase(
        string $baseUri
    ): string {
        $parts = parse_url($baseUri);

        if (
            $parts === false
            || empty($parts['scheme'])
            || empty($parts['host'])
        ) {
            throw new ConfigurationException(
                'invalid VolcSpeech base URI'
            );
        }

        $scheme = strtolower(
            (string)$parts['scheme']
        ) === 'https'
            ? 'wss'
            : 'ws';

        $host = (string)$parts['host'];

        if (
            str_contains($host, ':')
            && !str_starts_with($host, '[')
        ) {
            $host = '[' . $host . ']';
        }

        $port = isset($parts['port'])
            ? ':' . (int)$parts['port']
            : '';

        $basePath = trim(
            (string)($parts['path'] ?? ''),
            '/'
        );

        return $scheme . '://' . $host . $port
            . ($basePath === ''
                ? ''
                : '/' . $basePath);
    }
}
