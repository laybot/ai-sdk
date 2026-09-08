<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO\Asr;

final class RealtimeAsrResult
{
    /**
     * @param list<AsrUtterance> $utterances
     */
    public function __construct(
        public readonly int $code,
        public readonly int $event,
        public readonly bool $lastPackage,
        public readonly int $payloadSequence,
        public readonly int $payloadSize,
        public readonly string $text,
        public readonly ?string $translatedText = null,
        public readonly ?int $audioDurationMs = null,
        public readonly ?string $providerLogId = null,
        public readonly array $utterances = [],
        public readonly array $additions = [],
        public readonly array $raw = [],
    ) {
    }

    public function successful(): bool
    {
        return $this->code === 0;
    }

    public function definiteUtterances(): array
    {
        return array_values(array_filter(
            $this->utterances,
            static fn (AsrUtterance $utterance): bool =>
                $utterance->definite === true
        ));
    }
}
