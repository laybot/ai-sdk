<?php
declare(strict_types=1);

namespace LayBot\Ai\Enum;

enum VolcV3Event: int
{
    /*
     * Connection：客户端请求。
     */
    case START_CONNECTION = 1;
    case FINISH_CONNECTION = 2;

    /*
     * Connection：服务端响应。
     */
    case CONNECTION_STARTED = 50;
    case CONNECTION_FAILED = 51;
    case CONNECTION_FINISHED = 52;

    /*
     * Session：客户端请求。
     */
    case START_SESSION = 100;
    case CANCEL_SESSION = 101;
    case FINISH_SESSION = 102;

    /*
     * Session：服务端响应。
     */
    case SESSION_STARTED = 150;
    case SESSION_CANCELLED = 151;
    case SESSION_FINISHED = 152;
    case SESSION_FAILED = 153;

    /*
     * 流式文本输入。
     */
    case TASK_REQUEST = 200;

    /*
     * TTS 输出事件。
     */
    case SENTENCE_START = 350;
    case SENTENCE_END = 351;
    case TTS_RESPONSE = 352;

    public function sessionScoped(): bool
    {
        return match ($this) {
            self::START_SESSION,
            self::CANCEL_SESSION,
            self::FINISH_SESSION,
            self::SESSION_STARTED,
            self::SESSION_CANCELLED,
            self::SESSION_FINISHED,
            self::SESSION_FAILED,
            self::TASK_REQUEST,
            self::SENTENCE_START,
            self::SENTENCE_END,
            self::TTS_RESPONSE => true,

            default => false,
        };
    }

    public static function isSessionScopedValue(int $event): bool
    {
        $known = self::tryFrom($event);

        if ($known !== null) {
            return $known->sessionScoped();
        }

        /*
         * 为后续供应商新增 Session 事件保留兼容范围。
         */
        return $event >= 100;
    }
}
