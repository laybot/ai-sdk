<?php
declare(strict_types=1);

namespace LayBot\Ai\Enum;

enum BidirectionalTtsSessionState: string
{
    case NEW = 'new';
    case STARTING = 'starting';
    case STREAMING = 'streaming';
    case FINISHING = 'finishing';
    case CANCELLING = 'cancelling';
    case FINISHED = 'finished';
    case CANCELLED = 'cancelled';
    case FAILED = 'failed';

    public function isTerminal(): bool
    {
        return match ($this) {
            self::FINISHED,
            self::CANCELLED,
            self::FAILED => true,
            default => false,
        };
    }
}
