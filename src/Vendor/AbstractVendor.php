<?php
declare(strict_types=1);

namespace LayBot\Ai\Vendor;

use LayBot\Ai\AiClient;
use LayBot\Ai\Contract\ChatClientInterface;
use LayBot\Ai\Provider\ProviderClient;
use LayBot\Ai\Resource\RawClient;

/**
 * @phpstan-consistent-constructor
 */
abstract class AbstractVendor
{
    protected const PROVIDER = '';

    protected readonly AiClient $ai;

    protected readonly ProviderClient $providerClient;

    public function __construct(array|AiClient $config = [])
    {
        if ($config instanceof AiClient) {
            $this->ai = $config;
            $this->providerClient = $config->provider(
                static::PROVIDER
            );

            return;
        }

        $this->ai = new AiClient([
            'default_provider' => static::PROVIDER,
            'providers' => [
                static::PROVIDER => $config,
            ],
        ]);

        $this->providerClient = $this->ai->provider(
            static::PROVIDER
        );
    }

    public static function fromClient(
        AiClient $client
    ): static {
        return new static($client);
    }

    public function chat(): ChatClientInterface
    {
        return $this->providerClient->chat();
    }

    public function raw(): RawClient
    {
        return $this->providerClient->raw();
    }

    public function client(): AiClient
    {
        return $this->ai;
    }

    public function provider(): ProviderClient
    {
        return $this->providerClient;
    }
}
