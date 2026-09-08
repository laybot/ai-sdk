<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO\Tts;

final class TtsAudioChunk
{
    /**
     * $audio 是已经完成 Base64 解码的原始音频二进制。
     *
     * @param array<string,mixed> $metadata
     */
    public function __construct(
        public readonly int $sequence,
        public readonly string $audio,
        public readonly bool $final = false,
        public readonly array $metadata = [],
    ) {
        if ($this->sequence < 1) {
            throw new \InvalidArgumentException(
                'TTS audio sequence must be greater than zero'
            );
        }

        if ($this->audio === '') {
            throw new \InvalidArgumentException(
                'TTS audio chunk cannot be empty'
            );
        }
    }

    public function bytes(): int
    {
        return strlen($this->audio);
    }
}
