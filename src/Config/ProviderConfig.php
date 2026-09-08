<?php
declare(strict_types=1);

namespace LayBot\Ai\Config;

use LayBot\Ai\Contract\RequestClientFactoryInterface;
use LayBot\Ai\Exception\ConfigurationException;
use LayBot\Ai\Transport\DefaultRequestClientFactory;
use LayBot\Request\Support\Header;
use Psr\Log\LoggerInterface;

final class ProviderConfig
{
    /**
     * @param array<string,mixed> $headers
     * @param list<string> $sensitiveHeaders
     * @param array<string,string> $endpoints
     * @param array<string,mixed> $options
     */
    public function __construct(
        public readonly string $name,
        public readonly string $driver,
        public readonly string $baseUri,
        public readonly ?string $apiKey = null,
        public readonly array $headers = [],
        public readonly array $sensitiveHeaders = [],
        public readonly array $endpoints = [],
        public readonly array $options = [],
        public readonly bool $verifyTls = true,
        public readonly ?LoggerInterface $logger = null,
        public readonly RequestClientFactoryInterface  $requestClientFactory = new DefaultRequestClientFactory(),
        public readonly ?string $proxy = null,
    ) {
        if (trim($this->name) === '') {
            throw new ConfigurationException(
                'provider name is required'
            );
        }

        if (trim($this->driver) === '') {
            throw new ConfigurationException(
                'provider driver is required'
            );
        }

        if (
            $this->proxy !== null
            && preg_match(
                '/[\x00-\x20\x7f]/',
                $this->proxy
            ) === 1
        ) {
            throw new ConfigurationException(
                'provider proxy contains whitespace or control characters'
            );
        }
    }

    public static function fromArray(
        string $name,
        array $values,
        ?LoggerInterface $logger = null,
        ?RequestClientFactoryInterface $requestClientFactory =
        null
    ): self {
        $name = strtolower(trim($name));

        $lookupName = strtolower(trim(
            (string)($values['driver'] ?? $name)
        ));

        $defaults = ProviderDefaults::get($lookupName);

        $driver = strtolower(trim((string)(
            $values['driver']
            ?? $defaults['driver']
            ?? $lookupName
        )));

        $headers = Header::merge(
            (array)($defaults['headers'] ?? []),
            (array)($values['headers'] ?? []),
            (array)($values['custom_headers'] ?? [])
        );

        $sensitiveHeaders = self::normalizeNames(
            array_merge(
                (array)(
                    $defaults['sensitive_headers'] ?? []
                ),
                (array)(
                    $values['sensitive_headers'] ?? []
                )
            )
        );

        $effectiveLogger =
            $values['logger'] ?? $logger;

        if (
            $effectiveLogger !== null
            && !$effectiveLogger instanceof LoggerInterface
        ) {
            throw new ConfigurationException(
                'provider logger must implement LoggerInterface'
            );
        }

        $factory =
            $values['request_client_factory']
            ?? $requestClientFactory
            ?? new DefaultRequestClientFactory();

        if (
            !$factory instanceof
                RequestClientFactoryInterface
        ) {
            throw new ConfigurationException(
                'request_client_factory must implement '
                . RequestClientFactoryInterface::class
            );
        }

        return new self(
            name: $name,
            driver: $driver,
            baseUri: rtrim(
                (string)(
                    $values['base_uri']
                    ?? $values['base']
                    ?? $defaults['base_uri']
                ),
                '/'
            ),
            apiKey: self::nullableString(
                $values['api_key']
                ?? $values['apikey']
                ?? null
            ),
            headers: $headers,
            sensitiveHeaders: $sensitiveHeaders,
            endpoints: array_replace(
                (array)($defaults['endpoints'] ?? []),
                (array)($values['endpoints'] ?? [])
            ),
            options: array_replace_recursive(
                (array)($defaults['options'] ?? []),
                (array)($values['options'] ?? [])
            ),
            verifyTls: self::boolValue(
                $values['verify_tls']
                ?? $values['verify']
                ?? true,
                true
            ),
            logger: $effectiveLogger,
            requestClientFactory: $factory,
            proxy: self::nullableString(
                $values['proxy'] ?? null
            ),
        );
    }

    /**
     * 实例级或请求级网络覆盖。
     *
     * driver 决定协议，实例创建后禁止修改。
     */
    public function withOverrides(array $overrides): self
    {
        if (array_key_exists('driver', $overrides)) {
            $driver = strtolower(trim(
                (string)$overrides['driver']
            ));

            if ($driver !== $this->driver) {
                throw new ConfigurationException(
                    'provider driver cannot be changed by overrides; '
                    . 'create another provider instead'
                );
            }
        }

        if (
            array_key_exists(
                'request_client_factory',
                $overrides
            )
            && !$overrides['request_client_factory']
                instanceof RequestClientFactoryInterface
        ) {
            throw new ConfigurationException(
                'request_client_factory must implement '
                . RequestClientFactoryInterface::class
            );
        }

        $headers = Header::merge(
            $this->headers,
            (array)($overrides['headers'] ?? []),
            (array)($overrides['custom_headers'] ?? [])
        );

        $sensitiveHeaders = self::normalizeNames(
            array_merge(
                $this->sensitiveHeaders,
                (array)(
                    $overrides['sensitive_headers'] ?? []
                )
            )
        );

        $logger = $overrides['logger']
            ?? $this->logger;

        if (
            $logger !== null
            && !$logger instanceof LoggerInterface
        ) {
            throw new ConfigurationException(
                'provider logger must implement LoggerInterface'
            );
        }

        return new self(
            name: $this->name,
            driver: $this->driver,
            baseUri: rtrim(
                (string)(
                    $overrides['base_uri']
                    ?? $overrides['base']
                    ?? $this->baseUri
                ),
                '/'
            ),
            apiKey: array_key_exists(
                'api_key',
                $overrides
            )
                ? self::nullableString(
                    $overrides['api_key']
                )
                : (
                array_key_exists(
                    'apikey',
                    $overrides
                )
                    ? self::nullableString(
                    $overrides['apikey']
                )
                    : $this->apiKey
                ),
            headers: $headers,
            sensitiveHeaders: $sensitiveHeaders,
            endpoints: array_replace(
                $this->endpoints,
                (array)($overrides['endpoints'] ?? [])
            ),
            options: array_replace_recursive(
                $this->options,
                (array)(
                    $overrides['provider_options'] ?? []
                )
            ),
            verifyTls: self::boolValue(
                $overrides['verify_tls']
                ?? $overrides['verify']
                ?? $this->verifyTls,
                $this->verifyTls
            ),
            logger: $logger,
            requestClientFactory:
            $overrides['request_client_factory']
            ?? $this->requestClientFactory,
            proxy: array_key_exists('proxy', $overrides)
                ? self::nullableString($overrides['proxy'])
                : $this->proxy,
        );
    }

    public function endpoint(string $capability): string
    {
        $endpoint = $this->endpoints[$capability] ?? null;

        if (!is_string($endpoint) || $endpoint === '') {
            throw new ConfigurationException(sprintf(
                'provider "%s" has no endpoint for "%s"',
                $this->name,
                $capability
            ));
        }

        return $endpoint;
    }

    public function option(
        string $name,
        mixed $default = null
    ): mixed {
        return $this->options[$name] ?? $default;
    }

    private static function nullableString(
        mixed $value
    ): ?string {
        if ($value === null) {
            return null;
        }

        $value = trim((string)$value);

        return $value === '' ? null : $value;
    }

    private static function boolValue(
        mixed $value,
        bool $default
    ): bool {
        if (is_bool($value)) {
            return $value;
        }

        return match (strtolower(trim((string)$value))) {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off' => false,
            default => $default,
        };
    }

    /**
     * @return list<string>
     */
    private static function normalizeNames(
        array $values
    ): array {
        return array_values(array_unique(array_filter(
            array_map(
                static fn (mixed $value): string =>
                strtolower(trim((string)$value)),
                $values
            ),
            static fn (string $value): bool =>
                $value !== ''
        )));
    }
}
