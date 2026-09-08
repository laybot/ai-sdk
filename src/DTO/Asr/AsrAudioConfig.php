<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO\Asr;

use LayBot\Ai\Exception\ValidationException;

final class AsrAudioConfig
{
    private const FORMATS = [
        'raw',
        'wav',
        'mp3',
        'ogg',
        'pcm',
        'spx',
        'amr',
        'aac',
        'm4a',
    ];

    private const CODECS = [
        'raw',
        'opus',
    ];

    public function __construct(
        public readonly string $format,
        public readonly string $codec = 'raw',
        public readonly int $sampleRate = 16000,
        public readonly int $bits = 16,
        public readonly int $channels = 1,
        public readonly ?string $language = null,
    ) {
        if (!in_array($this->format, self::FORMATS, true)) {
            throw new ValidationException(
                "unsupported ASR audio format: {$this->format}"
            );
        }

        if (!in_array($this->codec, self::CODECS, true)) {
            throw new ValidationException(
                "unsupported ASR audio codec: {$this->codec}"
            );
        }

        if ($this->sampleRate < 1) {
            throw new ValidationException(
                'ASR sample rate must be greater than zero'
            );
        }

        if ($this->bits < 1) {
            throw new ValidationException(
                'ASR bits must be greater than zero'
            );
        }

        if (!in_array($this->channels, [1, 2], true)) {
            throw new ValidationException(
                'ASR channels must be 1 or 2'
            );
        }
    }

    public static function fromArray(array $values): self
    {
        return new self(
            format: strtolower(trim((string)(
                $values['format'] ?? 'wav'
            ))),
            codec: strtolower(trim((string)(
                $values['codec'] ?? 'raw'
            ))),
            sampleRate: (int)(
                $values['rate']
                ?? $values['sample_rate']
                ?? 16000
            ),
            bits: (int)($values['bits'] ?? 16),
            channels: (int)(
                $values['channel']
                ?? $values['channels']
                ?? 1
            ),
            language: self::nullableString(
                $values['language'] ?? null
            ),
        );
    }

    public function toArray(): array
    {
        $audio = [
            'format' => $this->format,
            'codec' => $this->codec,
            'rate' => $this->sampleRate,
            'bits' => $this->bits,
            'channel' => $this->channels,
        ];

        if ($this->language !== null) {
            $audio['language'] = $this->language;
        }

        return $audio;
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
