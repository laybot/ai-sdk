<?php
declare(strict_types=1);

namespace LayBot\Ai\Enum;

enum StreamEventType: string
{
    case START = 'start';
    case TEXT_DELTA = 'text_delta';
    case REASONING_DELTA = 'reasoning_delta';
    case ENCRYPTED_REASONING = 'encrypted_reasoning';
    case TOOL_CALL_DELTA = 'tool_call_delta';
    case USAGE = 'usage';
    case FINISH = 'finish';
    case ERROR = 'error';
}
