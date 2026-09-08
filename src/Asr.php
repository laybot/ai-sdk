<?php
declare(strict_types=1);

namespace LayBot\Ai;

use LayBot\Ai\Provider\VolcSpeech\Asr\VolcAsrClient;
use LayBot\Ai\Provider\VolcSpeech\Asr\VolcAucClient;
use LayBot\Ai\Provider\VolcSpeech\Asr\VolcRealtimeAsrClient;

final class Asr
{
    private readonly VolcAsrClient $client;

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
            ->asr();
    }

    public static function fromClient(
        AiClient $client,
        string $provider = 'volc-speech'
    ): self {
        return new self($provider, $client);
    }

    public function client(): VolcAsrClient
    {
        return $this->client;
    }

    public function auc(): VolcAucClient
    {
        return $this->client->auc();
    }

    public function realtime(): VolcRealtimeAsrClient
    {
        return $this->client->realtime();
    }
}
