<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO;

use LayBot\Ai\Enum\StreamEventType;

final class StreamEvent
{
    public function __construct(
        public readonly StreamEventType $type,
        public readonly int $sequence,
        public readonly string $provider,
        public readonly string $textDelta = '',
        /**
         * 当前累计正文的 UTF-8 字节数，不是 Unicode 字符数。
         */
        public readonly int $accumulatedTextLength = 0,
        public readonly ?string $model = null,
        public readonly ?string $providerRequestId = null,
        public readonly ?Usage $usage = null,
        public readonly ?string $finishReason = null,
        public readonly array $rawMetadata = [],
        public readonly ?\Throwable $error = null,
    ) {
    }
}
