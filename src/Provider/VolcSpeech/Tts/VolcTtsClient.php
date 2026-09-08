<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\VolcSpeech\Tts;

use LayBot\Ai\Config\ProviderConfig;
use LayBot\Ai\Contract\TtsClientInterface;

final class VolcTtsClient
{
    private ?VolcTtsHttpClient $http = null;

    private ?VolcVoiceClient $voice = null;

    private ?VolcBidirectionalTtsClient $bidirectional =
        null;

    public function __construct(
        private readonly ProviderConfig $config
    ) {
    }

    public function http(): TtsClientInterface
    {
        return $this->http
            ??= new VolcTtsHttpClient($this->config);
    }

    public function sse(): VolcTtsHttpClient
    {
        return $this->http
            ??= new VolcTtsHttpClient($this->config);
    }

    public function chunked(): VolcTtsHttpClient
    {
        return $this->http
            ??= new VolcTtsHttpClient($this->config);
    }

    public function voice(): VolcVoiceClient
    {
        return $this->voice
            ??= new VolcVoiceClient($this->config);
    }

    public function bidirectional():
    VolcBidirectionalTtsClient {
        return $this->bidirectional
            ??= new VolcBidirectionalTtsClient(
            $this->config
        );
    }
}
