<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\VolcSpeech\Asr;

use LayBot\Ai\Contract\RealtimeAsrListenerInterface;
use LayBot\Ai\Contract\RealtimeAsrSessionInterface;
use LayBot\Ai\DTO\Asr\RealtimeAsrResult;
use LayBot\Request\DTO\WebSocketCloseInfo;

class RealtimeAsrListener implements
    RealtimeAsrListenerInterface
{
    public function onReady(
        RealtimeAsrSessionInterface $session
    ): void {
    }

    public function onResult(
        RealtimeAsrSessionInterface $session,
        RealtimeAsrResult $result
    ): void {
    }

    public function onComplete(
        RealtimeAsrSessionInterface $session,
        RealtimeAsrResult $result
    ): void {
    }
    public function onCancelled(
        RealtimeAsrSessionInterface $session,
        ?string $reason
    ): void {
    }
    public function onBufferFull(
        RealtimeAsrSessionInterface $session
    ): void {
    }

    public function onBufferDrain(
        RealtimeAsrSessionInterface $session
    ): void {
    }

    public function onError(
        RealtimeAsrSessionInterface $session,
        \Throwable $error
    ): void {
    }

    public function onClose(
        RealtimeAsrSessionInterface $session,
        WebSocketCloseInfo $info
    ): void {
    }

}
