<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider;

use LayBot\Ai\Config\ProviderConfig;
use LayBot\Ai\Contract\ChatClientInterface;
use LayBot\Ai\Contract\ResponsesClientInterface;
use LayBot\Ai\DTO\ModelCapabilities;
use LayBot\Ai\Exception\UnsupportedCapabilityException;
use LayBot\Ai\Model\CapabilityRegistry;
use LayBot\Ai\Provider\Anthropic\AnthropicChat;
use LayBot\Ai\Provider\Gemini\GeminiChat;
use LayBot\Ai\Provider\LayBot\LayBotApiClient;
use LayBot\Ai\Provider\LayBot\LayBotBatchClient;
use LayBot\Ai\Provider\LayBot\LayBotCapabilityClient;
use LayBot\Ai\Provider\LayBot\LayBotPortalClient;
use LayBot\Ai\Provider\OpenAI\OpenAIResponsesClient;
use LayBot\Ai\Provider\OpenAICompatible\OpenAICompatibleChat;
use LayBot\Ai\Provider\VolcSpeech\Asr\VolcAsrClient;
use LayBot\Ai\Provider\VolcSpeech\Tts\VolcTtsClient;
use LayBot\Ai\Resource\OpenAI\OpenAIAudioClient;
use LayBot\Ai\Resource\OpenAI\OpenAIBatchesClient;
use LayBot\Ai\Resource\OpenAI\OpenAIEmbeddingsClient;
use LayBot\Ai\Resource\OpenAI\OpenAIFilesClient;
use LayBot\Ai\Resource\OpenAI\OpenAIFineTuningClient;
use LayBot\Ai\Resource\OpenAI\OpenAIImagesClient;
use LayBot\Ai\Resource\RawClient;

final class ProviderClient
{
    private readonly CapabilityRegistry
        $capabilityRegistry;

    private ?ChatClientInterface $chat = null;

    private ?ResponsesClientInterface $responses = null;

    private ?RawClient $raw = null;

    private ?OpenAIFilesClient $files = null;

    private OpenAIBatchesClient|LayBotBatchClient|null
        $batches = null;

    private ?OpenAIEmbeddingsClient $embeddings = null;

    private ?OpenAIFineTuningClient $fineTuning = null;

    private ?OpenAIImagesClient $images = null;

    private ?OpenAIAudioClient $audio = null;

    private ?LayBotPortalClient $portal = null;

    private ?LayBotApiClient $layBotApi = null;

    private ?VolcTtsClient $tts = null;

    private ?VolcAsrClient $asr = null;

    /**
     * @var array<string,LayBotCapabilityClient>
     */
    private array $layBotCapabilities = [];

    public function __construct(
        private readonly ProviderConfig $config,
        ?CapabilityRegistry $capabilityRegistry = null
    ) {
        $this->capabilityRegistry =
            $capabilityRegistry
            ?? new CapabilityRegistry();
    }

    public function name(): string
    {
        return $this->config->name;
    }

    public function driver(): string
    {
        return $this->config->driver;
    }

    public function config(): ProviderConfig
    {
        return $this->config;
    }

    public function chat(): ChatClientInterface
    {
        if ($this->chat !== null) {
            return $this->chat;
        }

        $this->chat = match ($this->config->driver) {
            'laybot',
            'openai',
            'deepseek',
            'ark',
            'qwen',
            'xai',
            'groq' => new OpenAICompatibleChat(
                $this->config
            ),

            'gemini' => new GeminiChat(
                $this->config
            ),

            'anthropic' => new AnthropicChat(
                $this->config
            ),

            'volc-speech' =>
            throw new UnsupportedCapabilityException(
                'volc-speech does not provide LLM Chat'
            ),

            default =>
            throw new UnsupportedCapabilityException(
                sprintf(
                    'provider driver "%s" does not support Chat',
                    $this->config->driver
                )
            ),
        };

        return $this->chat;
    }

    public function responses():
    ResponsesClientInterface {
        $this->assertDriver(
            ['openai', 'ark'],
            'Responses'
        );

        return $this->responses
            ??= new OpenAIResponsesClient(
            $this->config
        );
    }

    public function files(): OpenAIFilesClient
    {
        $this->assertDriver(
            ['openai', 'laybot', 'ark'],
            'Files'
        );

        return $this->files
            ??= new OpenAIFilesClient(
            $this->config
        );
    }

    public function batches():
    OpenAIBatchesClient|LayBotBatchClient {
        if ($this->batches !== null) {
            return $this->batches;
        }

        $this->batches = match (
        $this->config->driver
        ) {
            'openai' => new OpenAIBatchesClient(
                $this->config
            ),

            'laybot' => new LayBotBatchClient(
                $this->config
            ),

            default =>
            throw new UnsupportedCapabilityException(
                sprintf(
                    'provider "%s" does not support Batches',
                    $this->config->name
                )
            ),
        };

        return $this->batches;
    }

    public function embeddings():
    OpenAIEmbeddingsClient|LayBotCapabilityClient {
        if ($this->config->driver === 'laybot') {
            return $this->layBotCapability(
                'embed',
                '/v1/embeddings'
            );
        }

        $this->assertDriver(
            ['openai'],
            'Embeddings'
        );

        return $this->embeddings
            ??= new OpenAIEmbeddingsClient(
            $this->config
        );
    }

    public function fineTuning():
    OpenAIFineTuningClient|LayBotCapabilityClient {
        if ($this->config->driver === 'laybot') {
            return $this->layBotCapability(
                'tune',
                '/v1/fine_tuning/jobs'
            );
        }

        $this->assertDriver(
            ['openai'],
            'Fine-tuning'
        );

        return $this->fineTuning
            ??= new OpenAIFineTuningClient(
            $this->config
        );
    }

    public function images():
    OpenAIImagesClient|LayBotCapabilityClient {
        if ($this->config->driver === 'laybot') {
            return $this->layBotCapability(
                'vision',
                '/v1/images/generations'
            );
        }

        $this->assertDriver(
            ['openai'],
            'Images'
        );

        return $this->images
            ??= new OpenAIImagesClient(
            $this->config
        );
    }

    public function audio():
    OpenAIAudioClient|LayBotCapabilityClient {
        if ($this->config->driver === 'laybot') {
            return $this->layBotCapability(
                'audio',
                '/v1/audio/speech'
            );
        }

        $this->assertDriver(
            ['openai'],
            'Audio'
        );

        return $this->audio
            ??= new OpenAIAudioClient(
            $this->config
        );
    }

    public function portal(): LayBotPortalClient
    {
        $this->assertDriver(
            ['laybot'],
            'Portal'
        );

        return $this->portal
            ??= new LayBotPortalClient(
            $this->config
        );
    }

    public function layBotApi(): LayBotApiClient
    {
        $this->assertDriver(
            ['laybot'],
            'LayBot platform API'
        );

        return $this->layBotApi
            ??= new LayBotApiClient(
            $this->config
        );
    }

    public function tts(): VolcTtsClient
    {
        $this->assertDriver(
            ['volc-speech'],
            'TTS'
        );

        return $this->tts
            ??= new VolcTtsClient(
            $this->config
        );
    }

    public function asr(): VolcAsrClient
    {
        $this->assertDriver(
            ['volc-speech'],
            'ASR'
        );

        return $this->asr
            ??= new VolcAsrClient(
            $this->config
        );
    }

    public function raw(): RawClient
    {
        return $this->raw
            ??= new RawClient(
            $this->config
        );
    }

    public function capabilities(
        string $model
    ): ModelCapabilities {
        return $this->capabilityRegistry->resolve(
            provider: $this->config->driver,
            model: $model,
        );
    }

    private function layBotCapability(
        string $capability,
        string $endpoint
    ): LayBotCapabilityClient {
        $key = $capability . ':' . $endpoint;

        return $this->layBotCapabilities[$key]
            ??= new LayBotCapabilityClient(
            config: $this->config,
            capability: $capability,
            targetEndpoint: $endpoint,
        );
    }

    /**
     * @param list<string> $drivers
     */
    private function assertDriver(
        array $drivers,
        string $capability
    ): void {
        if (in_array(
            $this->config->driver,
            $drivers,
            true
        )) {
            return;
        }

        throw new UnsupportedCapabilityException(
            sprintf(
                'provider "%s" does not support %s',
                $this->config->name,
                $capability
            )
        );
    }
}
