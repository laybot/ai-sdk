<?php
declare(strict_types=1);

namespace LayBot\Ai\Enum;

enum CapabilitySupport: string
{
    case YES = 'yes';
    case NO = 'no';
    case UNKNOWN = 'unknown';

    public function supported(): bool
    {
        return $this === self::YES;
    }
}
