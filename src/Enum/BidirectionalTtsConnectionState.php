<?php
declare(strict_types=1);

namespace LayBot\Ai\Enum;

enum BidirectionalTtsConnectionState: string
{
    case CONNECTING = 'connecting';
    case STARTING = 'starting';
    case READY = 'ready';
    case FINISHING = 'finishing';
    case FAILED = 'failed';
    case CLOSED = 'closed';

    public function isTerminal(): bool
    {
        return $this === self::FAILED
            || $this === self::CLOSED;
    }
}
