<?php
declare(strict_types=1);

namespace LayBot\Ai\Contract;

use LayBot\Ai\Config\ProviderConfig;
use LayBot\Request\Contract\ClientInterface;

interface RequestClientFactoryInterface
{
    public function create(
        ProviderConfig $config
    ): ClientInterface;
}
