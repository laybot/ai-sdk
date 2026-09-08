<?php
declare(strict_types=1);

namespace LayBot\Ai\Contract;

use LayBot\Ai\Enum\RealtimeAsrSessionState;

interface RealtimeAsrSessionInterface
{
    public function requestId(): string;

    public function state(): RealtimeAsrSessionState;

    /**
     * 发送音频数据。
     *
     * $last=true 时，发送最后一个负序号包。
     */
    public function sendAudio(
        string $audio,
        bool $last = false
    ): void;

    /**
     * 未发送最后一包时，可使用本方法结束输入。
     *
     * 推荐将最后一段音频作为 $finalAudio 传入。
     */
    public function finish(
        string $finalAudio = ''
    ): void;

    public function cancel(
        ?string $reason = null
    ): void;

    public function bufferedBytes(): int;
}
