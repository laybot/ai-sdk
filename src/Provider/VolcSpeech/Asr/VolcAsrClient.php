<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\VolcSpeech\Asr;

use LayBot\Ai\Config\ProviderConfig;

final class VolcAsrClient
{
    private ?VolcAucClient $auc = null;
    private ?VolcRealtimeAsrClient $realtime = null;

    public function __construct(
        private readonly ProviderConfig $config
    ) {
    }

    public function auc(): VolcAucClient
    {
        return $this->auc
            ??= new VolcAucClient($this->config);
    }

    public function realtime(): VolcRealtimeAsrClient
    {
        return $this->realtime
            ??= new VolcRealtimeAsrClient(
            $this->config
        );
    }
}
