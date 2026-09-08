<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO;

final class ChatResult
{
    public function __construct(
        public readonly string $provider,
        public readonly string $text,
        public readonly string $model,
        public readonly ?string $providerRequestId,
        public readonly ?string $finishReason,
        public readonly Usage $usage,
        public readonly float $durationMs,
        public readonly string $reasoningText = '',
        public readonly ?string $encryptedReasoning = null,
        public readonly array $toolCalls = [],
        public readonly array $rawMetadata = [],
    ) {
    }
}
