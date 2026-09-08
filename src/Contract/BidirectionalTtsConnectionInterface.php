<?php
declare(strict_types=1);

namespace LayBot\Ai\Contract;

use LayBot\Ai\DTO\Tts\BidirectionalTtsRequest;
use LayBot\Ai\Enum\BidirectionalTtsConnectionState;

interface BidirectionalTtsConnectionInterface
{
    public function connectId(): string;

    public function state():
    BidirectionalTtsConnectionState;

    public function isReady(): bool;

    public function activeSession():
    ?BidirectionalTtsSessionInterface;

    public function startSession(
        array|BidirectionalTtsRequest $request
    ): BidirectionalTtsSessionInterface;

    /**
     * 正常结束 Connection。
     *
     * 存在活跃 Session 时禁止调用。
     */
    public function finish(): void;

    /**
     * 立即取消底层 WebSocket。
     */
    public function cancel(
        ?string $reason = null
    ): void;

    public function bufferedBytes(): int;
}
