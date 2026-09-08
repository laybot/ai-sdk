<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\VolcSpeech\Asr;

use LayBot\Ai\Config\ProviderConfig;
use LayBot\Ai\Contract\RealtimeAsrListenerInterface;
use LayBot\Ai\Contract\RealtimeAsrSessionInterface;
use LayBot\Ai\DTO\Asr\RealtimeAsrRequest;
use LayBot\Ai\Exception\ConfigurationException;
use LayBot\Ai\Protocol\VolcAsrV3\VolcAsrV3FrameCodec;
use LayBot\Request\DTO\WebSocketRequest;
use LayBot\Request\Support\Header;

final class VolcRealtimeAsrClient
{
    public function __construct(
        private readonly ProviderConfig $config
    ) {
    }

    public function connectAsync(
        array|RealtimeAsrRequest $request,
        RealtimeAsrListenerInterface $listener,
        array $options = []
    ): RealtimeAsrSessionInterface {
        $effective = $this->config->withOverrides(
            $options
        );

        if (!$request instanceof RealtimeAsrRequest) {
            if (
                !array_key_exists(
                    'resource_id',
                    $request
                )
                && !array_key_exists(
                    'resourceId',
                    $request
                )
            ) {
                $resourceId = $effective->option(
                    'sauc_resource_id'
                );

                if (
                    is_string($resourceId)
                    && trim($resourceId) !== ''
                ) {
                    $request['resource_id'] =
                        trim($resourceId);
                }
            }

            $request =
                RealtimeAsrRequest::fromArray($request);
        }

        if ($effective->apiKey === null) {
            throw new ConfigurationException(
                'VolcSpeech API Key is required'
            );
        }

        $requestId = $request->effectiveRequestId();

        $headers = Header::merge(
            [
                'X-Api-Key' => $effective->apiKey,
                'X-Api-Resource-Id' =>
                    $request->resourceId,
                'X-Api-Request-Id' =>
                    $requestId,
            ],
            $effective->headers
        );


        $requestClient =
            $effective->requestClientFactory->create(
                $effective
            );

        $codec = new VolcAsrV3FrameCodec(
            maxCompressedBytes: (int)(
                $options['max_payload_bytes']
                ?? 16_777_216
            ),
            maxInflatedBytes: (int)(
                $options['max_inflated_bytes']
                ?? 67_108_864
            )
        );

        $session = new VolcRealtimeAsrSession(
            providerName: $effective->name,
            id: $requestId,
            request: $request,
            codec: $codec,
            listener: $listener,
        );

        $endpoint = $this->resolveEndpoint(
            $effective,
            $request,
            $options
        );

        $native = $requestClient->connectWebSocketAsync(
            new WebSocketRequest(
                url: $endpoint,
                headers: $headers,
                verify: $effective->verifyTls,
                connectTimeout: (float)(
                    $options['connect_timeout'] ?? 10
                ),
                idleTimeout: (float)(
                    $options['idle_timeout'] ?? 180
                ),
                pingInterval: (float)(
                    $options['ping_interval'] ?? 30
                ),
                closeTimeout: (float)(
                    $options['close_timeout'] ?? 5
                ),
                maxMessageBytes: (int)(
                    $options['max_message_bytes']
                    ?? 16_777_216
                ),
                lowWaterMark: (int)(
                    $options['low_water_mark']
                    ?? 1_048_576
                ),
                highWaterMark: (int)(
                    $options['high_water_mark']
                    ?? 4_194_304
                ),
                hardBufferLimit: (int)(
                    $options['hard_buffer_limit']
                    ?? 16_777_216
                ),
                proxy: array_key_exists('proxy', $options)
                    ? (
                    $options['proxy'] === null
                        ? null
                        : (string)$options['proxy']
                    )
                    : $effective->proxy,
                allowCrossOrigin: (bool)(
                    $options['allow_cross_origin']
                    ?? false
                ),
                forwardCrossOriginCredentials: (bool)(
                    $options[
                    'forward_cross_origin_credentials'
                    ] ?? false
                ),
            ),
            $session
        );

        $session->attachNative($native);

        return $session;
    }

    private function resolveEndpoint(
        ProviderConfig $config,
        RealtimeAsrRequest $request,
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

        $configured = $config->endpoint(
            $request->endpoint->value
        );

        if (preg_match('#^wss?://#i', $configured)) {
            return $configured;
        }

        return $this->webSocketBase(
                $config->baseUri
            ) . '/' . ltrim($configured, '/');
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
