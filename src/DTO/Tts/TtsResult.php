<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO\Tts;

final class TtsResult
{
    /**
     * @param list<TtsSentence> $sentences
     * @param array<string,mixed> $rawMetadata
     */
    public function __construct(
        public readonly string $provider,
        public readonly string $status,
        public readonly string $clientRequestId,
        public readonly ?string $providerRequestId,
        public readonly ?string $providerLogId,
        public readonly TtsUsage $usage,
        public readonly int $audioBytes,
        public readonly int $audioChunks,
        public readonly float $durationMs,
        public readonly bool $completed,
        public readonly bool $cancelled,
        public readonly array $sentences = [],
        public readonly array $rawMetadata = [],
    ) {
    }
}
