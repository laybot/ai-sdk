<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO;

final class ChatStreamResult
{
    public function __construct(
        public readonly string $provider,
        public readonly string $text,
        public readonly string $reasoningText,
        public readonly ?string $encryptedReasoning,
        public readonly ?string $model,
        public readonly ?string $providerRequestId,
        public readonly ?string $finishReason,
        public readonly Usage $usage,
        public readonly float $durationMs,
        public readonly float $firstTokenDurationMs,
        public readonly bool $receivedAnyDelta,
        public readonly bool $completed,
        public readonly bool $possiblyCharged,
        public readonly array $toolCalls = [],
        public readonly array $rawMetadata = [],
    ) {
    }
}
