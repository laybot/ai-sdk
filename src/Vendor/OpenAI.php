<?php
declare(strict_types=1);

namespace LayBot\Ai\Vendor;

use LayBot\Ai\Contract\ResponsesClientInterface;
use LayBot\Ai\Resource\OpenAI\OpenAIAudioClient;
use LayBot\Ai\Resource\OpenAI\OpenAIBatchesClient;
use LayBot\Ai\Resource\OpenAI\OpenAIEmbeddingsClient;
use LayBot\Ai\Resource\OpenAI\OpenAIFilesClient;
use LayBot\Ai\Resource\OpenAI\OpenAIFineTuningClient;
use LayBot\Ai\Resource\OpenAI\OpenAIImagesClient;

final class OpenAI extends AbstractVendor
{
    protected const PROVIDER = 'openai';

    public function responses(): ResponsesClientInterface
    {
        return $this->providerClient->responses();
    }

    public function files(): OpenAIFilesClient
    {
        return $this->providerClient->files();
    }

    public function batches(): OpenAIBatchesClient
    {
        /** @var OpenAIBatchesClient */
        return $this->providerClient->batches();
    }

    public function embeddings(): OpenAIEmbeddingsClient
    {
        /** @var OpenAIEmbeddingsClient */
        return $this->providerClient->embeddings();
    }

    public function fineTuning(): OpenAIFineTuningClient
    {
        /** @var OpenAIFineTuningClient */
        return $this->providerClient->fineTuning();
    }

    public function images(): OpenAIImagesClient
    {
        /** @var OpenAIImagesClient */
        return $this->providerClient->images();
    }

    public function audio(): OpenAIAudioClient
    {
        /** @var OpenAIAudioClient */
        return $this->providerClient->audio();
    }
}
