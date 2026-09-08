<?php
declare(strict_types=1);

namespace LayBot\Ai\Contract;

use LayBot\Ai\DTO\Tts\TtsResult;
use LayBot\Ai\DTO\Tts\TtsStreamEvent;
use LayBot\Request\DTO\WebSocketCloseInfo;

interface BidirectionalTtsListenerInterface
{
    public function onConnectionReady(
        BidirectionalTtsConnectionInterface $connection
    ): void;

    public function onSessionStarted(
        BidirectionalTtsConnectionInterface $connection,
        BidirectionalTtsSessionInterface $session
    ): void;

    public function onEvent(
        BidirectionalTtsConnectionInterface $connection,
        BidirectionalTtsSessionInterface $session,
        TtsStreamEvent $event
    ): void;

    public function onSessionCompleted(
        BidirectionalTtsConnectionInterface $connection,
        BidirectionalTtsSessionInterface $session,
        TtsResult $result
    ): void;

    public function onBufferFull(
        BidirectionalTtsConnectionInterface $connection
    ): void;

    public function onBufferDrain(
        BidirectionalTtsConnectionInterface $connection
    ): void;

    public function onError(
        BidirectionalTtsConnectionInterface $connection,
        \Throwable $error
    ): void;

    public function onClose(
        BidirectionalTtsConnectionInterface $connection,
        WebSocketCloseInfo $info
    ): void;
}
