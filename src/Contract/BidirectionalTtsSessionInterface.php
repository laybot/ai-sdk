<?php
declare(strict_types=1);

namespace LayBot\Ai\Contract;

use LayBot\Ai\Enum\BidirectionalTtsSessionState;

interface BidirectionalTtsSessionInterface
{
    public function sessionId(): string;

    public function state():
    BidirectionalTtsSessionState;

    public function appendText(string $text): void;

    /**
     * 结束文本输入，等待 SessionFinished。
     */
    public function finish(): void;

    public function cancel(
        ?string $reason = null
    ): void;

    public function audioBytes(): int;

    public function audioChunks(): int;
}
