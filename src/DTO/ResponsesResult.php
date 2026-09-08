<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO;

final class ResponsesResult
{
    /**
     * @param list<array<string,mixed>> $output
     * @param array<string,mixed> $rawMetadata
     */
    public function __construct(
        public readonly string $provider,
        public readonly string $id,
        public readonly string $model,
        public readonly string $status,
        public readonly string $text,
        public readonly Usage $usage,
        public readonly float $durationMs,
        public readonly bool $completed,
        public readonly array $output = [],
        public readonly array $rawMetadata = [],
    ) {
    }
}
