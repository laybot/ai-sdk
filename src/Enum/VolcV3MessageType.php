<?php
declare(strict_types=1);

namespace LayBot\Ai\Enum;

enum VolcV3MessageType: int
{
    /**
     * 客户端完整请求。
     */
    case CLIENT_FULL_REQUEST = 0x1;

    /**
     * 服务端完整响应。
     */
    case SERVER_FULL_RESPONSE = 0x9;

    /**
     * 服务端音频响应。
     *
     * 部分语音产品会使用该类型返回音频。
     */
    case SERVER_AUDIO_RESPONSE = 0xB;

    /**
     * 服务端错误响应。
     */
    case SERVER_ERROR_RESPONSE = 0xF;
}
