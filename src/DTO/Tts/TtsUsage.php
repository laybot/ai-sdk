<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO\Tts;

final class TtsUsage
{
    /**
     * @param array<string,mixed> $raw
     */
    public function __construct(
        public readonly int $textWords = 0,
        public readonly array $raw = [],
    ) {
    }

    public static function fromArray(array $usage): self
    {
        return new self(
            textWords: (int)($usage['text_words'] ?? 0),
            raw: $usage,
        );
    }
}
