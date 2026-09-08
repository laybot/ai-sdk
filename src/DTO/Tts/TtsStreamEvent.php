<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO\Tts;

use LayBot\Ai\Enum\TtsStreamEventType;

final class TtsStreamEvent
{
    /**
     * @param array<string,mixed> $raw
     */
    public function __construct(
        public readonly TtsStreamEventType $type,
        public readonly int $sequence,
        public readonly int $providerEvent,
        public readonly ?TtsAudioChunk $audio = null,
        public readonly ?TtsSentence $sentence = null,
        public readonly ?TtsUsage $usage = null,
        public readonly ?string $clientRequestId = null,
        public readonly ?string $providerRequestId = null,
        public readonly ?string $providerLogId = null,
        public readonly array $raw = [],
        public readonly ?\Throwable $error = null,
    ) {
    }
}
