<?php
declare(strict_types=1);

namespace LayBot\Ai\Enum;

enum AucTaskState: string
{
    case SUCCEEDED = 'succeeded';
    case PROCESSING = 'processing';
    case QUEUED = 'queued';
    case SILENCE = 'silence';
    case FAILED = 'failed';
    case UNKNOWN = 'unknown';

    public static function fromStatusCode(
        ?string $statusCode
    ): self {
        return match ($statusCode) {
            '20000000' => self::SUCCEEDED,
            '20000001' => self::PROCESSING,
            '20000002' => self::QUEUED,
            '20000003' => self::SILENCE,
            null, '' => self::UNKNOWN,
            default => self::FAILED,
        };
    }

    public function terminal(): bool
    {
        return match ($this) {
            self::SUCCEEDED,
            self::SILENCE,
            self::FAILED => true,

            default => false,
        };
    }

    public function successful(): bool
    {
        return $this === self::SUCCEEDED;
    }

    public function hasSpeechResult(): bool
    {
        return $this === self::SUCCEEDED;
    }
}
