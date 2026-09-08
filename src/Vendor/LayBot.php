<?php
declare(strict_types=1);

namespace LayBot\Ai\Vendor;

use LayBot\Ai\Provider\LayBot\LayBotApiClient;
use LayBot\Ai\Provider\LayBot\LayBotBatchClient;
use LayBot\Ai\Provider\LayBot\LayBotCapabilityClient;
use LayBot\Ai\Provider\LayBot\LayBotPortalClient;
use LayBot\Ai\Resource\OpenAI\OpenAIFilesClient;

/**
 * LayBot 自研聚合模型供应商。
 *
 * 供应商代表协议，不代表网络线路。
 */
final class LayBot extends AbstractVendor
{
    protected const PROVIDER = 'laybot';

    public function files(): OpenAIFilesClient
    {
        return $this->providerClient->files();
    }

    public function batches(): LayBotBatchClient
    {
        /** @var LayBotBatchClient */
        return $this->providerClient->batches();
    }

    public function embeddings(): LayBotCapabilityClient
    {
        /** @var LayBotCapabilityClient */
        return $this->providerClient->embeddings();
    }

    public function fineTuning(): LayBotCapabilityClient
    {
        /** @var LayBotCapabilityClient */
        return $this->providerClient->fineTuning();
    }

    public function images(): LayBotCapabilityClient
    {
        /** @var LayBotCapabilityClient */
        return $this->providerClient->images();
    }

    public function audio(): LayBotCapabilityClient
    {
        /** @var LayBotCapabilityClient */
        return $this->providerClient->audio();
    }

    public function portal(): LayBotPortalClient
    {
        return $this->providerClient->portal();
    }

    public function api(): LayBotApiClient
    {
        return $this->providerClient->layBotApi();
    }
}
