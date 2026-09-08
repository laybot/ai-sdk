<?php
declare(strict_types=1);

namespace LayBot\Ai\Enum;

enum VolcAsrV3MessageType: int
{
    case CLIENT_FULL_REQUEST = 0x1;
    case CLIENT_AUDIO_ONLY_REQUEST = 0x2;
    case SERVER_FULL_RESPONSE = 0x9;
    case SERVER_ERROR_RESPONSE = 0xF;
}
