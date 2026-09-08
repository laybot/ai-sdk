<?php
declare(strict_types=1);

namespace LayBot\Ai\Resource;

use LayBot\Ai\Config\ProviderConfig;
use LayBot\Ai\Support\ExceptionMapper;
use LayBot\Ai\Support\HttpRuntime;
use LayBot\Request\DTO\Response;
use LayBot\Request\Support\Header;

final class RawClient
{
    private HttpRuntime $runtime;

    public function __construct(
        private readonly ProviderConfig $config
    ) {
        $this->runtime = new HttpRuntime($config);
    }

    /**
     * $requestOptions 是 request-sdk 原始请求参数：
     * json/query/body/form_params/multipart 等。
     *
     * $options 是供应商运行参数：
     * base_uri/api_key/headers/verify_tls 等。
     */
    public function request(
        string $method,
        string $path,
        array $requestOptions = [],
        array $options = []
    ): Response {
        if (isset($requestOptions['headers'])) {
            $options['headers'] = Header::merge(
                (array)($options['headers'] ?? []),
                (array)$requestOptions['headers']
            );

            unset($requestOptions['headers']);
        }

        [$http, $httpOptions, $effective] =
            $this->runtime->prepare($options);

        try {
            return $http->request(
                $method,
                $path,
                array_merge(
                    $httpOptions,
                    $requestOptions
                )
            );
        } catch (\Throwable $error) {
            throw ExceptionMapper::provider(
                $effective->name,
                $error
            );
        }
    }
}
