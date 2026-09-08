<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO\Asr;

final class AsrWord
{
    public function __construct(
        public readonly string $text,
        public readonly ?int $startTimeMs = null,
        public readonly ?int $endTimeMs = null,
        public readonly array $raw = [],
    ) {
    }

    public static function fromArray(array $word): self
    {
        return new self(
            text: (string)($word['text'] ?? ''),
            startTimeMs: isset($word['start_time'])
                ? (int)$word['start_time']
                : null,
            endTimeMs: isset($word['end_time'])
                ? (int)$word['end_time']
                : null,
            raw: $word,
        );
    }
}
