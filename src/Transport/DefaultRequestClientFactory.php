<?php
declare(strict_types=1);

namespace LayBot\Ai\Transport;

use LayBot\Ai\Config\ProviderConfig;
use LayBot\Ai\Contract\RequestClientFactoryInterface;
use LayBot\Request\Client;
use LayBot\Request\Contract\ClientInterface;
use LayBot\Request\Signer\NoneSigner;

final class DefaultRequestClientFactory implements
    RequestClientFactoryInterface
{
    public function create(
        ProviderConfig $config
    ): ClientInterface {
        $sensitiveHeaders = array_values(
            array_unique([
                ...$config->sensitiveHeaders,
                'authorization',
                'proxy-authorization',
                'x-api-key',
                'x-api-token',
                'x-goog-api-key',
                'x-api-app-key',
                'x-api-access-key',
            ])
        );

        $options = [
            'base_uri' => $config->baseUri,
            'signer' => new NoneSigner(),
            'verify' => $config->verifyTls,
            'retry' => 0,
            'sensitive_headers' =>
                $sensitiveHeaders,
            'log_bodies' => (bool)$config->option(
                'log_bodies',
                false
            ),
        ];
        if ($config->proxy !== null) {
            $options['proxy'] = $config->proxy;
        }
        if ($config->logger !== null) {
            $options['logger'] = $config->logger;
        }

        if (is_array($config->option('timeouts'))) {
            $options['timeouts'] =
                $config->option('timeouts');
        }

        return new Client($options);
    }
}
