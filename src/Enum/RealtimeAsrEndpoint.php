<?php
declare(strict_types=1);

namespace LayBot\Ai\Enum;

enum RealtimeAsrEndpoint: string
{
    /**
     * 单向流式识别：
     * 流式输入音频，整句返回识别结果。
     */
    case NOSTREAM = 'sauc_nostream';

    /**
     * 双向流式实时识别：
     * 边发送音频，边返回识别结果。
     */
    case ASYNC = 'sauc_async';

    public static function fromMixed(
        self|string $endpoint
    ): self {
        if ($endpoint instanceof self) {
            return $endpoint;
        }

        return match (strtolower(trim($endpoint))) {
            'nostream',
            'bigmodel_nostream',
            'sauc_nostream' => self::NOSTREAM,

            'async',
            'bidirectional',
            'bigmodel_async',
            'sauc_async' => self::ASYNC,

            default => throw new \InvalidArgumentException(
                "unsupported realtime ASR endpoint: {$endpoint}"
            ),
        };
    }
}
