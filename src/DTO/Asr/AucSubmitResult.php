<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO\Asr;

final class AucSubmitResult
{
    public function __construct(
        public readonly string $taskId,
        public readonly string $resourceId,
        public readonly bool $accepted,
        public readonly ?string $statusCode,
        public readonly ?string $message,
        public readonly ?string $providerLogId,
        public readonly array $raw = [],
    ) {
    }
}
