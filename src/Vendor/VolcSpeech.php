<?php
declare(strict_types=1);

namespace LayBot\Ai\Vendor;

use LayBot\Ai\Provider\VolcSpeech\Asr\VolcAsrClient;
use LayBot\Ai\Provider\VolcSpeech\Tts\VolcTtsClient;

/**
 * 火山语音供应商。
 *
 * Ark：
 *     豆包方舟大模型。
 *
 * VolcSpeech：
 *     火山ASR、TTS、声音复刻等语音能力。
 */
final class VolcSpeech extends AbstractVendor
{
    protected const PROVIDER = 'volc-speech';

    public function tts(): VolcTtsClient
    {
        return $this->providerClient->tts();
    }

    public function asr(): VolcAsrClient
    {
        return $this->providerClient->asr();
    }
}
