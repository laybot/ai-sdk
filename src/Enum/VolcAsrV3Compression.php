<?php
declare(strict_types=1);

namespace LayBot\Ai\Enum;

enum VolcAsrV3Compression: int
{
    case NONE = 0x0;
    case GZIP = 0x1;
}
