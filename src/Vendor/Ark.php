<?php
declare(strict_types=1);

namespace LayBot\Ai\Vendor;

use LayBot\Ai\Contract\ResponsesClientInterface;
use LayBot\Ai\Resource\OpenAI\OpenAIFilesClient;

/**
 * 火山方舟大模型。
 *
 * ASR/TTS 由 VolcSpeech 独立提供。
 */
final class Ark extends AbstractVendor
{
    protected const PROVIDER = 'ark';

    public function responses(): ResponsesClientInterface
    {
        return $this->providerClient->responses();
    }

    public function files(): OpenAIFilesClient
    {
        return $this->providerClient->files();
    }
}
