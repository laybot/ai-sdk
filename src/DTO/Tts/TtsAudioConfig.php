<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO\Tts;

final class TtsAudioConfig
{
    /**
     * @param array<string,mixed> $extra
     */
    public function __construct(
        public readonly string $format = 'mp3',
        public readonly int $sampleRate = 24000,
        public readonly ?int $bitRate = 64000,
        public readonly array $extra = [],
    ) {
        if (trim($this->format) === '') {
            throw new \InvalidArgumentException(
                'TTS audio format is required'
            );
        }

        if ($this->sampleRate < 1) {
            throw new \InvalidArgumentException(
                'TTS sample rate must be greater than zero'
            );
        }

        if (
            $this->bitRate !== null
            && $this->bitRate < 1
        ) {
            throw new \InvalidArgumentException(
                'TTS bit rate must be greater than zero'
            );
        }
    }

    public static function fromArray(array $values): self
    {
        $known = [
            'format',
            'sample_rate',
            'sampleRate',
            'bit_rate',
            'bitRate',
        ];

        $extra = array_diff_key(
            $values,
            array_flip($known)
        );

        $bitRateProvided =
            array_key_exists('bit_rate', $values)
            || array_key_exists('bitRate', $values);

        $bitRateValue = $values['bit_rate']
            ?? $values['bitRate']
            ?? null;

        return new self(
            format: (string)($values['format'] ?? 'mp3'),
            sampleRate: (int)(
                $values['sample_rate']
                ?? $values['sampleRate']
                ?? 24000
            ),
            bitRate: !$bitRateProvided
                ? 64000
                : (
                $bitRateValue === null
                    ? null
                    : (int)$bitRateValue
                ),
            extra: $extra,
        );
    }


    /**
     * 转成火山 req_params.audio_params。
     */
    public function toArray(): array
    {
        $audio = [
            'format' => $this->format,
            'sample_rate' => $this->sampleRate,
        ];

        if ($this->bitRate !== null) {
            $audio['bit_rate'] = $this->bitRate;
        }

        return array_replace($audio, $this->extra);
    }
}
