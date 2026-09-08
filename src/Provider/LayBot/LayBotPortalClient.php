<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\LayBot;

use LayBot\Ai\DTO\ProviderResponse;
use LayBot\Ai\Resource\AbstractResourceClient;

final class LayBotPortalClient extends
    AbstractResourceClient
{
    public function call(
        string $method,
        string $path,
        array $parameters = [],
        array $options = [],
        bool $idempotent = false
    ): ProviderResponse {
        $method = strtoupper($method);

        $safeMethod = in_array(
            $method,
            ['GET', 'HEAD', 'OPTIONS'],
            true
        );

        $requestOptions = $safeMethod
            ? ['query' => $parameters]
            : [
                'json' => $parameters === []
                    ? (object)[]
                    : $parameters,
            ];

        return parent::call(
            $method,
            $path,
            $requestOptions,
            [
                ...$options,
                'retry' => $safeMethod
                    ? ($options['retry'] ?? false)
                    : false,
            ],
            $idempotent || $safeMethod
        );
    }

    public function models(
        array $options = []
    ): ProviderResponse {
        /*
         * 保留现有 LayBot 网关使用 POST 的协议。
         */
        return $this->call(
            'POST',
            '/v1/models',
            [],
            $options
        );
    }

    public function documentUsage(
        array $parameters = [],
        array $options = []
    ): ProviderResponse {
        return $this->call(
            'POST',
            '/v1/usage/doc',
            $parameters,
            $options
        );
    }

    public function accountUsage(
        array $options = []
    ): ProviderResponse {
        return $this->call(
            'POST',
            '/v1/usage/account',
            [],
            $options
        );
    }
}
