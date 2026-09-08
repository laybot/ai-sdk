<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO\Asr;

use LayBot\Ai\Enum\AucTaskState;

final class AucResult
{
    /**
     * @param list<AsrUtterance> $utterances
     */
    public function __construct(
        public readonly string $taskId,
        public readonly string $resourceId,
        public readonly AucTaskState $state,
        public readonly string $text,
        public readonly array $utterances = [],
        public readonly ?string $statusCode = null,
        public readonly ?string $message = null,
        public readonly ?string $providerLogId = null,
        public readonly ?string $translatedText = null,
        public readonly array $raw = [],
    ) {
    }

    public function completed(): bool
    {
        return $this->state->terminal();
    }

    public function successful(): bool
    {
        return $this->state->successful();
    }
}
