<?php
declare(strict_types=1);

namespace LayBot\Ai\Config;

use LayBot\Ai\Contract\RequestClientFactoryInterface;
use LayBot\Ai\Exception\ConfigurationException;
use LayBot\Ai\Transport\DefaultRequestClientFactory;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class AiConfig
{
    /**
     * @var array<string,array<string,mixed>>
     */
    private array $providers;

    public readonly RequestClientFactoryInterface
        $requestClientFactory;

    /**
     * @param array<string,array<string,mixed>> $providers
     * @param array<string,array<string,array<string,mixed>>> $capabilities
     */
    public function __construct(
        array $providers = [],
        public readonly string $defaultProvider = 'laybot',
        public readonly LoggerInterface $logger =
        new NullLogger(),
        ?RequestClientFactoryInterface $requestClientFactory =
        null,
        public readonly array $capabilities = [],
    ) {
        $normalized = [];

        foreach ($providers as $name => $config) {
            if (!is_array($config)) {
                throw new ConfigurationException(
                    "provider {$name} configuration must be an array"
                );
            }

            $normalized[
            strtolower(trim((string)$name))
            ] = $config;
        }

        $this->providers = $normalized;

        $this->requestClientFactory =
            $requestClientFactory
            ?? new DefaultRequestClientFactory();
    }

    public static function fromArray(array $values): self
    {
        $factory =
            $values['request_client_factory'] ?? null;

        if (
            $factory !== null
            && !$factory instanceof
                RequestClientFactoryInterface
        ) {
            throw new ConfigurationException(
                'request_client_factory must implement '
                . RequestClientFactoryInterface::class
            );
        }

        $logger = $values['logger'] ?? null;

        if (
            $logger !== null
            && !$logger instanceof LoggerInterface
        ) {
            throw new ConfigurationException(
                'logger must implement LoggerInterface'
            );
        }

        return new self(
            providers: is_array(
                $values['providers'] ?? null
            )
                ? $values['providers']
                : [],
            defaultProvider: strtolower(trim((string)(
                $values['default_provider']
                ?? 'laybot'
            ))),
            logger: $logger ?? new NullLogger(),
            requestClientFactory: $factory,
            capabilities: is_array(
                $values['capabilities'] ?? null
            )
                ? $values['capabilities']
                : [],
        );
    }

    public function provider(
        string $name
    ): ProviderConfig {
        $name = strtolower(trim($name));

        if ($name === '') {
            throw new ConfigurationException(
                'provider name cannot be empty'
            );
        }

        $values = $this->providers[$name] ?? [];

        if (
            $values === []
            && !ProviderDefaults::has($name)
        ) {
            throw new ConfigurationException(
                "provider is not configured: {$name}"
            );
        }

        return ProviderConfig::fromArray(
            name: $name,
            values: $values,
            logger: $this->logger,
            requestClientFactory:
            $this->requestClientFactory,
        );
    }
}
