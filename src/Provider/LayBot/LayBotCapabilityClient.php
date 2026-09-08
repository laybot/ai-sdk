<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\LayBot;

use LayBot\Ai\Config\ProviderConfig;
use LayBot\Ai\DTO\ProviderResponse;
use LayBot\Ai\Resource\AbstractResourceClient;

final class LayBotCapabilityClient extends
    AbstractResourceClient
{
    public function __construct(
        ProviderConfig $config,
        private readonly string $capability,
        private readonly ?string $targetEndpoint = null
    ) {
        parent::__construct($config);

        if (trim($this->capability) === '') {
            throw new \InvalidArgumentException(
                'LayBot capability is required'
            );
        }
    }

    public function create(
        array $request,
        array $options = []
    ): ProviderResponse {
        $payload = $request;
        $payload['capability'] = $this->capability;

        if (
            $this->targetEndpoint !== null
            && !array_key_exists('endpoint', $payload)
        ) {
            $payload['endpoint'] =
                $this->targetEndpoint;
        }

        return $this->call(
            'POST',
            $options['endpoint']
            ?? $this->endpoint('chat', '/v1/chat'),
            ['json' => $payload],
            [
                ...$options,
                'retry' => false,
            ]
        );
    }
}
