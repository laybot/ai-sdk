<?php
declare(strict_types=1);

namespace LayBot\Ai\Contract;

use LayBot\Ai\DTO\Asr\AucRequest;
use LayBot\Ai\DTO\Asr\AucResult;
use LayBot\Ai\DTO\Asr\AucSubmitResult;

interface AsrClientInterface
{
    public function submit(
        array|AucRequest $request,
        array $options = []
    ): AucSubmitResult;

    public function query(
        string $taskId,
        string $resourceId = 'volc.seedasr.auc',
        array $options = []
    ): AucResult;

    public function recognizeFlash(
        array|AucRequest $request,
        array $options = []
    ): AucResult;
}
