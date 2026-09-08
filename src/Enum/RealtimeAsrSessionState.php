<?php
declare(strict_types=1);

namespace LayBot\Ai\Enum;

enum RealtimeAsrSessionState: string
{
    case CONNECTING = 'connecting';
    case STARTING = 'starting';
    case STREAMING = 'streaming';
    case FINISHING = 'finishing';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';
    case FAILED = 'failed';
    case CLOSED = 'closed';

    public function terminal(): bool
    {
        return match ($this) {
            self::COMPLETED,
            self::CANCELLED,
            self::FAILED,
            self::CLOSED => true,

            default => false,
        };
    }
}
