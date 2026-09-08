<?php
declare(strict_types=1);

namespace LayBot\Ai;

use LayBot\Ai\Provider\VolcSpeech\Tts\VolcTtsClient;
use LayBot\Ai\Provider\VolcSpeech\Tts\VolcTtsHttpClient;
use LayBot\Ai\Provider\VolcSpeech\Tts\VolcVoiceClient;
use LayBot\Ai\Provider\VolcSpeech\Tts\VolcBidirectionalTtsClient;

final class Tts
{
    private readonly VolcTtsClient $client;

    public function __construct(
        string $provider = 'volc-speech',
        array|AiClient $config = []
    ) {
        $ai = $config instanceof AiClient
            ? $config
            : new AiClient([
                'default_provider' => $provider,
                'providers' => [
                    $provider => $config,
                ],
            ]);

        $this->client = $ai
            ->provider($provider)
            ->tts();
    }

    public static function fromClient(
        AiClient $client,
        string $provider = 'volc-speech'
    ): self {
        return new self($provider, $client);
    }

    public function client(): VolcTtsClient
    {
        return $this->client;
    }

    public function sse(): VolcTtsHttpClient
    {
        return $this->client->sse();
    }

    public function chunked(): VolcTtsHttpClient
    {
        return $this->client->chunked();
    }

    public function voice(): VolcVoiceClient
    {
        return $this->client->voice();
    }

    public function bidirectional(): VolcBidirectionalTtsClient {
        return $this->client->bidirectional();
    }
}
