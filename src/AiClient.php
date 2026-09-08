<?php
declare(strict_types=1);

namespace LayBot\Ai;

use LayBot\Ai\Config\AiConfig;
use LayBot\Ai\Contract\ChatClientInterface;
use LayBot\Ai\Model\CapabilityRegistry;
use LayBot\Ai\Provider\ProviderClient;
use LayBot\Ai\Provider\VolcSpeech\Asr\VolcAsrClient;
use LayBot\Ai\Provider\VolcSpeech\Tts\VolcTtsClient;

final class AiClient
{
    private readonly AiConfig $config;

    private readonly CapabilityRegistry $capabilities;

    /**
     * @var array<string,ProviderClient>
     */
    private array $providers = [];

    public function __construct(
        array|AiConfig $config = []
    ) {
        $this->config = $config instanceof AiConfig
            ? $config
            : AiConfig::fromArray($config);

        $this->capabilities =
            new CapabilityRegistry(
                $this->config->capabilities
            );
    }

    public static function fromArray(
        array $config
    ): self {
        return new self($config);
    }

    public function provider(
        ?string $name = null,
        array $overrides = []
    ): ProviderClient {
        $name = strtolower(trim(
            $name ?? $this->config->defaultProvider
        ));

        if ($name === '') {
            throw new \InvalidArgumentException(
                'provider name cannot be empty'
            );
        }

        /*
         * 存在实例级覆盖时不缓存，防止租户API Key、
         * base_uri或Header污染其他调用。
         */
        if ($overrides !== []) {
            return new ProviderClient(
                config: $this->config
                    ->provider($name)
                    ->withOverrides($overrides),
                capabilityRegistry:
                $this->capabilities,
            );
        }

        return $this->providers[$name]
            ??= new ProviderClient(
            config: $this->config->provider($name),
            capabilityRegistry:
            $this->capabilities,
        );
    }

    public function chat(
        ?string $provider = null,
        array $overrides = []
    ): ChatClientInterface {
        return $this
            ->provider($provider, $overrides)
            ->chat();
    }

    public function tts(
        string $provider = 'volc-speech',
        array $overrides = []
    ): VolcTtsClient {
        return $this
            ->provider($provider, $overrides)
            ->tts();
    }

    public function asr(
        string $provider = 'volc-speech',
        array $overrides = []
    ): VolcAsrClient {
        return $this
            ->provider($provider, $overrides)
            ->asr();
    }

    public function capabilities():
    CapabilityRegistry {
        return $this->capabilities;
    }
}
