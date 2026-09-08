<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests\Support;

use LayBot\Ai\Config\ProviderConfig;
use LayBot\Ai\Contract\RequestClientFactoryInterface;
use LayBot\Request\Contract\ClientInterface;

final class FakeRequestClientFactory implements
    RequestClientFactoryInterface
{
    public function __construct(
        public readonly FakeRequestClient $client
    ) {
    }

    public function create(
        ProviderConfig $config
    ): ClientInterface {
        return $this->client;
    }
}
