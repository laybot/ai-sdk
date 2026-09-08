<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO\Asr;

final class AsrUtterance
{
    /**
     * @param list<AsrWord> $words
     */
    public function __construct(
        public readonly string $text,
        public readonly ?int $startTimeMs = null,
        public readonly ?int $endTimeMs = null,
        public readonly ?string $speakerId = null,
        public readonly ?bool $definite = null,
        public readonly ?string $source = null,
        public readonly ?string $translatedText = null,
        public readonly array $words = [],
        public readonly array $additions = [],
        public readonly array $raw = [],
    ) {
    }

    public static function fromArray(array $utterance): self
    {
        $words = [];

        foreach (
            is_array($utterance['words'] ?? null)
                ? $utterance['words']
                : []
            as $word
        ) {
            if (is_array($word)) {
                $words[] = AsrWord::fromArray($word);
            }
        }

        $additions = $utterance['additions'] ?? [];

        if (is_string($additions) && $additions !== '') {
            try {
                $decoded = json_decode(
                    $additions,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );

                $additions = is_array($decoded)
                    ? $decoded
                    : ['value' => $decoded];
            } catch (\JsonException) {
                $additions = [
                    '_raw' => $additions,
                ];
            }
        }

        return new self(
            text: (string)($utterance['text'] ?? ''),
            startTimeMs: isset($utterance['start_time'])
                ? (int)$utterance['start_time']
                : null,
            endTimeMs: isset($utterance['end_time'])
                ? (int)$utterance['end_time']
                : null,
            speakerId: self::nullableString(
                $utterance['speaker_id'] ?? null
            ),
            definite: array_key_exists(
                'definite',
                $utterance
            )
                ? (bool)$utterance['definite']
                : null,
            source: self::nullableString(
                $utterance['source'] ?? null
            ),
            translatedText: self::nullableString(
                $utterance['translated_text'] ?? null
            ),
            words: $words,
            additions: is_array($additions)
                ? $additions
                : [],
            raw: $utterance,
        );
    }

    private static function nullableString(
        mixed $value
    ): ?string {
        if ($value === null) {
            return null;
        }

        $value = trim((string)$value);

        return $value === '' ? null : $value;
    }
}
