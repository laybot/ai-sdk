<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO\Tts;

final class TtsSentence
{
    /**
     * @param list<mixed> $words
     * @param list<mixed> $phonemes
     * @param array<string,mixed> $raw
     */
    public function __construct(
        public readonly string $text,
        public readonly array $words = [],
        public readonly array $phonemes = [],
        public readonly ?int $startTimeMs = null,
        public readonly ?int $endTimeMs = null,
        public readonly array $raw = [],
    ) {
    }

    public static function fromArray(array $sentence): self
    {
        return new self(
            text: (string)($sentence['text'] ?? ''),
            words: is_array($sentence['words'] ?? null)
                ? $sentence['words']
                : [],
            phonemes: is_array(
                $sentence['phonemes'] ?? null
            )
                ? $sentence['phonemes']
                : [],
            startTimeMs: isset($sentence['start_time'])
                ? (int)$sentence['start_time']
                : (
                isset($sentence['start_time_ms'])
                    ? (int)$sentence['start_time_ms']
                    : null
                ),
            endTimeMs: isset($sentence['end_time'])
                ? (int)$sentence['end_time']
                : (
                isset($sentence['end_time_ms'])
                    ? (int)$sentence['end_time_ms']
                    : null
                ),
            raw: $sentence,
        );
    }
}
