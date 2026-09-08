<?php
declare(strict_types=1);

namespace LayBot\Ai\Support;

use LayBot\Ai\Config\ProviderConfig;
use LayBot\Request\Contract\ClientInterface;
use LayBot\Request\Support\Header;

final class HttpRuntime
{
    private ClientInterface $defaultClient;

    public function __construct(
        private readonly ProviderConfig $config
    ) {
        $this->defaultClient =
            $config->requestClientFactory->create($config);
    }

    public function config(
        array $options = []
    ): ProviderConfig {
        return $this->config->withOverrides($options);
    }

    /**
     * @return array{
     *     0:ClientInterface,
     *     1:array<string,mixed>,
     *     2:ProviderConfig
     * }
     */
    public function prepare(
        array $options = []
    ): array {
        $effective = $this->config($options);

        $clientConfigurationChanged =
            $effective->baseUri !== $this->config->baseUri
            || $effective->verifyTls
            !== $this->config->verifyTls
            || $effective->sensitiveHeaders
            !== $this->config->sensitiveHeaders
            || $effective->logger !== $this->config->logger
            || $effective->requestClientFactory
            !== $this->config->requestClientFactory
            || $effective->proxy !== $this->config->proxy;

        $client = $clientConfigurationChanged
            ? $effective->requestClientFactory
                ->create($effective)
            : $this->defaultClient;

        /*
         * 后面的 Header 覆盖前面的 Header。
         *
         * 厂商默认鉴权
         *     < 项目/实例 Header
         *     < 单次 HTTP Header
         */
        $headers = Header::merge(
            $this->authenticationHeaders($effective),
            $effective->headers
        );

        $http = is_array($options['http'] ?? null)
            ? $options['http']
            : [];

        foreach ([
                     'query',
                     'body',
                     'form_params',
                     'multipart',
                     'proxy',
                     'cancellation',
                     'timeouts',
                     'connect_timeout',
                     'request_timeout',
                     'idle_timeout',
                     'max_response_bytes',
                     'max_event_bytes',
                     'max_line_bytes',
                     'sink',
                 ] as $key) {
            if (array_key_exists($key, $options)) {
                $http[$key] = $options[$key];
            }
        }

        $http['headers'] = Header::merge(
            $headers,
            (array)($http['headers'] ?? [])
        );

        /*
         * 生成式请求默认禁止透明重试。
         */
        $http['retry'] = $options['retry'] ?? false;
        $http['idempotent'] =
            (bool)($options['idempotent'] ?? false);

        return [$client, $http, $effective];
    }

    /**
     * @return array<string,string>
     */
    public function authenticationHeaders(
        ProviderConfig $config
    ): array {
        if ($config->apiKey === null) {
            return [];
        }

        return match ($config->driver) {
            'laybot' => [
                'X-API-Key' => $config->apiKey,
            ],

            'gemini' => [
                'X-Goog-Api-Key' => $config->apiKey,
            ],

            'anthropic' => [
                'X-Api-Key' => $config->apiKey,
            ],

            'volc-speech' => [
                'X-Api-Key' => $config->apiKey,
            ],

            default => [
                'Authorization' =>
                    'Bearer ' . $config->apiKey,
            ],
        };
    }
}
