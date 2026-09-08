<?php
declare(strict_types=1);

namespace LayBot\Ai\Resource;

use LayBot\Ai\Config\ProviderConfig;
use LayBot\Ai\DTO\ProviderResponse;
use LayBot\Ai\Support\ExceptionMapper;
use LayBot\Ai\Support\HttpRuntime;
use LayBot\Request\DTO\Response;
use LayBot\Request\Support\Header;

abstract class AbstractResourceClient
{
    protected readonly HttpRuntime $runtime;

    public function __construct(
        protected readonly ProviderConfig $config
    ) {
        $this->runtime = new HttpRuntime($config);
    }

    /**
     * @param array<string,mixed> $requestOptions
     * @param array<string,mixed> $options
     */
    protected function call(
        string $method,
        string $path,
        array $requestOptions = [],
        array $options = [],
        bool $idempotent = false
    ): ProviderResponse {
        if (isset($requestOptions['headers'])) {
            $options['headers'] = Header::merge(
                (array)($options['headers'] ?? []),
                (array)$requestOptions['headers']
            );

            unset($requestOptions['headers']);
        }

        $options['idempotent'] ??= $idempotent;

        [$http, $httpOptions, $effective] =
            $this->runtime->prepare($options);

        try {
            $response = $http->request(
                $method,
                $path,
                array_merge($httpOptions, $requestOptions)
            );

            return ProviderResponse::fromHttp(
                $effective->name,
                $response
            );
        } catch (\Throwable $error) {
            throw ExceptionMapper::provider(
                $effective->name,
                $error
            );
        }
    }

    /**
     * 供二进制响应使用。
     *
     * @param array<string,mixed> $requestOptions
     * @param array<string,mixed> $options
     */
    protected function callRaw(
        string $method,
        string $path,
        array $requestOptions = [],
        array $options = [],
        bool $idempotent = false
    ): Response {
        if (isset($requestOptions['headers'])) {
            $options['headers'] = Header::merge(
                (array)($options['headers'] ?? []),
                (array)$requestOptions['headers']
            );

            unset($requestOptions['headers']);
        }

        $options['idempotent'] ??= $idempotent;

        [$http, $httpOptions, $effective] =
            $this->runtime->prepare($options);

        try {
            return $http->request(
                $method,
                $path,
                array_merge($httpOptions, $requestOptions)
            );
        } catch (\Throwable $error) {
            throw ExceptionMapper::provider(
                $effective->name,
                $error
            );
        }
    }

    protected function endpoint(
        string $name,
        string $fallback
    ): string {
        $endpoint = $this->config->endpoints[$name] ?? null;

        return is_string($endpoint) && $endpoint !== ''
            ? $endpoint
            : $fallback;
    }

    protected static function encodePath(string $value): string
    {
        return rawurlencode($value);
    }
}
