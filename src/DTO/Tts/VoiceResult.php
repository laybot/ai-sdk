<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO\Tts;

final class VoiceResult
{
    /**
     * @param list<array<string,mixed>> $speakerStatus
     * @param array<string,mixed> $raw
     */
    public function __construct(
        public readonly string $speakerId,
        public readonly int $status,
        public readonly ?int $modelType,
        public readonly ?int $modelVersion,
        public readonly ?string $language,
        public readonly ?int $createTime,
        public readonly ?int $availableTrainingTimes,
        public readonly array $speakerStatus,
        public readonly ?string $providerLogId,
        public readonly array $raw,
    ) {
    }

    public function availableForSynthesis(): bool
    {
        return in_array($this->status, [2, 4], true);
    }

    public function supportsClone20(): bool
    {
        foreach ($this->speakerStatus as $status) {
            $modelType = isset($status['model_type'])
                ? (int)$status['model_type']
                : null;

            if (in_array($modelType, [4, 5], true)) {
                return true;
            }
        }

        return false;
    }
}
