<?php
declare(strict_types=1);

namespace LayBot\Ai\Model;

use LayBot\Ai\DTO\ModelCapabilities;
use LayBot\Ai\Enum\CapabilitySupport as S;

final class CapabilityRegistry
{
    /**
     * @var array<string,array<string,array<string,mixed>>>
     */
    private array $overrides = [];

    public function __construct(array $configuration = [])
    {
        foreach ($configuration as $provider => $models) {
            if (!is_array($models)) {
                continue;
            }

            foreach ($models as $model => $capabilities) {
                if (is_array($capabilities)) {
                    $this->register(
                        (string)$provider,
                        (string)$model,
                        $capabilities
                    );
                }
            }
        }
    }

    public function register(
        string $provider,
        string $model,
        array $capabilities
    ): void {
        $provider = strtolower(trim($provider));
        $model = strtolower(trim($model));

        if ($provider === '' || $model === '') {
            throw new \InvalidArgumentException(
                'provider and model are required'
            );
        }

        $this->overrides[$provider][$model] =
            $capabilities;
    }

    public function resolve(
        string $provider,
        string $model
    ): ModelCapabilities {
        $provider = strtolower(trim($provider));
        $model = strtolower(trim($model));

        $capabilities = $this->protocolDefaults(
            $provider,
            $model
        );

        $wildcard = $this->overrides[$provider]['*']
            ?? [];

        $exact = $this->overrides[$provider][$model]
            ?? [];

        return $capabilities->withOverrides(
            array_replace($wildcard, $exact)
        );
    }

    private function protocolDefaults(
        string $provider,
        string $model
    ): ModelCapabilities {
        $chatProviders = [
            'laybot',
            'openai',
            'deepseek',
            'ark',
            'qwen',
            'xai',
            'groq',
            'gemini',
            'anthropic',
            'claude',
        ];

        if (!in_array($provider, $chatProviders, true)) {
            return ModelCapabilities::unknown(
                $provider,
                $model
            );
        }

        /*
         * 这里只描述协议层已知能力。
         * 视觉、文件、推理等模型级能力默认UNKNOWN，
         * 避免根据模型名称猜测。
         */
        return new ModelCapabilities(
            provider: $provider,
            model: $model,
            supportsText: S::YES,
            supportsStream: S::YES,
            supportsVision: S::UNKNOWN,
            supportsImageUrl: S::UNKNOWN,
            supportsImageBase64: S::UNKNOWN,
            supportsFile: S::UNKNOWN,
            supportsFileUpload: in_array(
                $provider,
                ['openai', 'laybot', 'ark'],
                true
            )
                ? S::YES
                : S::UNKNOWN,
            supportsUsageInStream: S::UNKNOWN,
            supportsSystemMessage: S::YES,
            supportsJsonOutput: S::UNKNOWN,
            supportsTools: S::UNKNOWN,
            supportsReasoning: S::UNKNOWN,
        );
    }
}
