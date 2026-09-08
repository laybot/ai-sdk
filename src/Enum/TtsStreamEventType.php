<?php
declare(strict_types=1);

namespace LayBot\Ai\Enum;

enum TtsStreamEventType: string
{
    /**
     * HTTP 响应已经建立或 TTS 会话已经开始。
     */
    case START = 'start';

    /**
     * 收到音频二进制数据。
     */
    case AUDIO_CHUNK = 'audio_chunk';

    /**
     * 收到句子信息。
     */
    case SENTENCE = 'sentence';

    /**
     * 收到计费量。
     */
    case USAGE = 'usage';

    /**
     * 合成正常完成。
     */
    case FINISH = 'finish';

    /**
     * 合成被取消。
     */
    case CANCELLED = 'cancelled';

    /**
     * 未映射但协议合法的供应商事件。
     */
    case RAW = 'raw';

    /**
     * 合成失败。
     */
    case ERROR = 'error';
}
