<?php
declare(strict_types=1);

namespace LayBot\Ai\Contract;

use LayBot\Ai\DTO\Asr\RealtimeAsrResult;
use LayBot\Request\DTO\WebSocketCloseInfo;

interface RealtimeAsrListenerInterface
{
    /**
     * WebSocket 已建立，初始化请求已经成功写入发送队列，
     * 现在可以开始发送音频。
     */
    public function onReady(
        RealtimeAsrSessionInterface $session
    ): void;

    public function onResult(
        RealtimeAsrSessionInterface $session,
        RealtimeAsrResult $result
    ): void;

    public function onComplete(
        RealtimeAsrSessionInterface $session,
        RealtimeAsrResult $result
    ): void;

    public function onCancelled(
        RealtimeAsrSessionInterface $session,
        ?string $reason
    ): void;

    public function onBufferFull(
        RealtimeAsrSessionInterface $session
    ): void;

    public function onBufferDrain(
        RealtimeAsrSessionInterface $session
    ): void;

    public function onError(
        RealtimeAsrSessionInterface $session,
        \Throwable $error
    ): void;

    public function onClose(
        RealtimeAsrSessionInterface $session,
        WebSocketCloseInfo $info
    ): void;
}
